# SPDX-License-Identifier: AGPL-3.0-only
"""Bounded local media test using the official XC_VM Fanout test source.

Requires an independently verified upstream binary and matching source checkout.
Creates three private Unix-socket listeners plus an upstream loopback test source.
No public listener, real customer, third-party media, or XC_VM license bypass.
"""
import argparse
import asyncio
import json
import os
import subprocess
import socket
import tempfile
import time
import uuid
from pathlib import Path


def curl(socket, path, *args):
    return subprocess.check_output(["curl", "-fsS", "--max-time", "8", "--unix-socket",
                                    str(socket), *args, "http://localhost" + path], stderr=subprocess.DEVNULL)


def wait_for(check, timeout=30):
    deadline = time.monotonic() + timeout
    while time.monotonic() < deadline:
        try:
            return check()
        except (OSError, ValueError, subprocess.SubprocessError):
            time.sleep(.2)
    raise RuntimeError("local service did not become ready")


async def viewer(socket, seconds, capture=False):
    reader, writer = await asyncio.open_unix_connection(str(socket))
    sid = uuid.uuid4().hex
    payload = 0
    sample = bytearray()
    try:
        writer.write(f"GET /live/high?prebuffer=0&c={sid} HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n\r\n".encode())
        await writer.drain()
        headers = await asyncio.wait_for(reader.readuntil(b"\r\n\r\n"), 10)
        if not headers.startswith(b"HTTP/1.1 200"):
            raise RuntimeError("viewer did not receive HTTP 200")
        chunked = b"transfer-encoding: chunked" in headers.lower()
        start = time.monotonic()
        async with asyncio.timeout(seconds):
            while True:
                if chunked:
                    size = int((await reader.readline()).split(b";", 1)[0].strip(), 16)
                    if not size:
                        break
                    # Bound each chunk to keep the test's memory predictable.
                    if size > 16 * 1024 * 1024:
                        raise RuntimeError("unexpectedly large media chunk")
                    data = await reader.readexactly(size)
                    await reader.readexactly(2)
                else:
                    data = await reader.read(65536)
                    if not data:
                        break
                payload += len(data)
                if capture and len(sample) < 12 * 1024 * 1024:
                    sample.extend(data)
        raise RuntimeError("viewer ended before the capture window")
    except TimeoutError:
        if not payload:
            raise RuntimeError("no media received")
        return payload, bytes(sample), time.monotonic() - start
    finally:
        writer.close()
        try:
            await writer.wait_closed()
        except (BrokenPipeError, ConnectionResetError):
            pass


def read_process(pid):
    """Read telemetry for an owned local fanout process only (Linux)."""
    try:
        stat = Path(f"/proc/{pid}/stat").read_text().rsplit(")", 1)[1].split()
        ticks = int(stat[11]) + int(stat[12])  # original /proc stat fields 14 and 15
        status = Path(f"/proc/{pid}/status").read_text().splitlines()
        rss = next(int(line.split()[1]) for line in status if line.startswith("VmRSS:"))
        return ticks, rss
    except (OSError, ValueError, IndexError, StopIteration):
        return None


async def monitor_processes(pids, stop, records):
    while not stop.is_set():
        for pid in pids:
            reading = read_process(pid)
            if reading is not None:
                records[pid].append((time.monotonic(), *reading))
        await asyncio.sleep(.5)


def process_summary(pids, records):
    result = []
    ticks_per_second = os.sysconf("SC_CLK_TCK")
    for pid in pids:
        rows = records[pid]
        if len(rows) < 2:
            result.append({"samples": len(rows), "average_cpu_percent_of_one_core": None, "peak_rss_mib": None})
            continue
        elapsed = rows[-1][0] - rows[0][0]
        result.append({"samples": len(rows),
                       "average_cpu_percent_of_one_core": round((rows[-1][1]-rows[0][1])/ticks_per_second/max(elapsed,.001)*100,2),
                       "peak_rss_mib": round(max(row[2] for row in rows)/1024,2)})
    return result


async def run_load(nodes, count, duration, temp, pids=()):
    # Independent node instances; 60/20/20 manual placement matches the example.
    alloc = [count * 3 // 5, count // 5]
    alloc.append(count - sum(alloc))
    tasks = [asyncio.create_task(viewer(node / "http.sock", duration, capture=(i == 0 and j == 0)))
             for i, (node, n) in enumerate(zip(nodes, alloc)) for j in range(n)]
    start = time.monotonic()
    stop = asyncio.Event()
    records = {pid: [] for pid in pids}
    monitor = asyncio.create_task(monitor_processes(pids, stop, records))
    try:
        await asyncio.sleep(min(2.0, duration / 2))
        connections = []
        for node in nodes:
            try:
                data = json.loads(await asyncio.to_thread(curl, node / "ctl.sock", "/connections"))
                connections.append(len(data) if isinstance(data, list) else data)
            except (OSError, ValueError, subprocess.SubprocessError):
                connections.append(None)
        values = await asyncio.gather(*tasks, return_exceptions=True)
    finally:
        stop.set()
        await monitor
        for task in tasks:
            if not task.done():
                task.cancel()
        await asyncio.gather(*tasks, return_exceptions=True)
    good = [v for v in values if not isinstance(v, BaseException)]
    sample = next((v[1] for v in good if v[1]), b"")
    decode_ok = False
    if sample:
        capture = temp / f"capture-{count}.ts"
        capture.write_bytes(sample)
        frames = subprocess.run(["ffmpeg", "-v", "error", "-i", str(capture), "-map", "0:v:0",
                                 "-vf", "fps=2", "-f", "framemd5", "-"],
                                capture_output=True, text=True, timeout=30)
        hashes = {line.split(",")[-1].strip() for line in frames.stdout.splitlines()
                  if line and not line.startswith("#")}
        decode_ok = frames.returncode == 0 and len(hashes) >= 2
    total_bytes = sum(v[0] for v in good)
    rates = [round(v[0] * 8 / max(v[2], .001) / 1000000, 3) for v in good]
    return {"requested": count, "allocations": alloc, "successful": len(good),
            "failed": count - len(good), "sample_decodes_and_moves": decode_ok,
            "payload_bytes": total_bytes, "aggregate_client_mbps": round(sum(rates), 2),
            "min_client_mbps": min(rates, default=0), "observed_connections": connections,
            "errors": [str(v) for v in values if isinstance(v, BaseException)][:5],
            "process_telemetry": process_summary(pids, records),
            "elapsed_seconds": round(time.monotonic() - start, 2),
            "pass": len(good) == count and decode_ok and connections == alloc}


async def wait_connections(nodes, expected, seconds=6):
    deadline = time.monotonic() + seconds
    last = None
    while time.monotonic() < deadline:
        try:
            last = [len(json.loads(await asyncio.to_thread(curl, n / "ctl.sock", "/connections")))
                    for n in nodes]
            if last == expected:
                return last
        except (OSError, ValueError, subprocess.SubprocessError):
            pass
        await asyncio.sleep(.2)
    raise RuntimeError(f"expected connections {expected}, got {last}")


async def run_failover(nodes, primary_proc, temp):
    """Local 200-client case: lose node A and explicitly reconnect 120 viewers.

    Manual allocation models the safe surviving capacity (100+100). This does
    not test automatic XC_VM authorization, router redirects or WAN failover.
    """
    tasks_primary = [asyncio.create_task(viewer(nodes[0] / "http.sock", 15)) for _ in range(120)]
    tasks_survive = [asyncio.create_task(viewer(node / "http.sock", 15))
                     for node in nodes[1:] for _ in range(40)]
    replacements = []
    try:
        baseline = await wait_connections(nodes, [120, 40, 40])
        primary_proc.terminate()
        try:
            await asyncio.to_thread(primary_proc.wait, 5)
        except subprocess.TimeoutExpired:
            primary_proc.kill()
            await asyncio.to_thread(primary_proc.wait)
        dropped = await asyncio.gather(*tasks_primary, return_exceptions=True)
        replacements = [asyncio.create_task(viewer(node / "http.sock", 8, capture=(i == 0 and j == 0)))
                        for i, node in enumerate(nodes[1:]) for j in range(60)]
        observed = await wait_connections(nodes[1:], [100, 100])
        reconnected = await asyncio.gather(*replacements, return_exceptions=True)
        surviving = await asyncio.gather(*tasks_survive, return_exceptions=True)
        good = [v for v in reconnected if not isinstance(v, BaseException)]
        sample = next((v[1] for v in good if v[1]), b"")
        decode_ok = False
        if sample:
            capture = temp / "failover-capture.ts"
            capture.write_bytes(sample)
            frames = subprocess.run(["ffmpeg", "-v", "error", "-i", str(capture), "-map", "0:v:0",
                                     "-vf", "fps=2", "-f", "framemd5", "-"],
                                    capture_output=True, text=True, timeout=30)
            hashes = {line.split(",")[-1].strip() for line in frames.stdout.splitlines()
                      if line and not line.startswith("#")}
            decode_ok = frames.returncode == 0 and len(hashes) >= 2
        lost = sum(isinstance(v, BaseException) for v in dropped)
        intact = sum(not isinstance(v, BaseException) for v in surviving)
        return {"baseline_connections": baseline, "failed_node": "hamilton",
                "disconnected": lost, "reconnected": len(good), "survivors_uninterrupted": intact,
                "surviving_connections": observed, "sample_decodes_and_moves": decode_ok,
                "pass": lost == 120 and len(good) == 120 and intact == 80 and observed == [100, 100] and decode_ok}
    finally:
        all_tasks = tasks_primary + tasks_survive + replacements
        for task in all_tasks:
            if not task.done():
                task.cancel()
        await asyncio.gather(*all_tasks, return_exceptions=True)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--fanout-binary", required=True, type=Path)
    p.add_argument("--upstream-checkout", required=True, type=Path)
    p.add_argument("--counts", nargs="+", type=int, default=[100, 300, 500])
    p.add_argument("--seconds", type=float, default=6)
    p.add_argument("--output", type=Path, required=True)
    p.add_argument("--failover", action="store_true", help="also test local node process loss and explicit client reconnect")
    a = p.parse_args()
    if not 3 <= a.seconds <= 30 or any(n < 1 or n > 500 for n in a.counts):
        p.error("use 3–30 seconds and 1–500 local clients per test")
    processes = []
    results = []
    failure = None
    failover_result = None
    with tempfile.TemporaryDirectory(prefix="xcf-") as directory:
        temp = Path(directory)
        try:
            # Explicitly report restricted Unix sockets before launching anything.
            with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as probe:
                probe.bind(str(temp / "preflight.sock"))
            origin = temp / "origin"
            origin.mkdir()
            with (temp / "origin.log").open("wb") as log:
                proc = subprocess.Popen(["python3", str(a.upstream_checkout.resolve() / "test/bench.py"),
                                         "sources", "serve", "--out", str(origin), "--port", "0"],
                                        stdout=log, stderr=log)
            processes.append(proc)
            address = wait_for(lambda: json.loads((origin / "address.json").read_text()))
            nodes = []
            for label in ("hamilton", "toronto", "cloud"):
                node = temp / label
                node.mkdir()
                (node / "config.json").write_text(json.dumps({"hls_target_sec": 2, "hls_window": 4,
                                                            "grace_sec": 10, "source_backend": "auto"}))
                with (node / "daemon.log").open("wb") as log:
                    proc = subprocess.Popen([str(a.fanout_binary.resolve()), "-sock", str(node / "http.sock"),
                                             "-ctl", str(node / "ctl.sock"), "-ingestdir", str(node / "ingest"),
                                             "-config", str(node / "config.json")], stdout=log, stderr=log)
                processes.append(proc)
                wait_for(lambda: curl(node / "http.sock", "/healthz"))
                curl(node / "ctl.sock", "/streams/high", "-X", "PUT", "-H", "Content-Type: application/json",
                     "--data", json.dumps({"urls": [f"http://127.0.0.1:{address['port']}/ts/high"]}))
                wait_for(lambda: curl(node / "ctl.sock", "/probe/high?wait=5000"), timeout=35)
                nodes.append(node)
            for count in a.counts:
                result = asyncio.run(run_load(nodes, count, a.seconds, temp, [proc.pid for proc in processes[1:]]) )
                results.append(result)
                print(json.dumps(result), flush=True)
            if a.failover:
                # Wait for completed viewers to leave the connection registry.
                asyncio.run(wait_connections(nodes, [0, 0, 0]))
                failover_result = asyncio.run(run_failover(nodes, processes[1], temp))
                print(json.dumps({"failover": failover_result}), flush=True)
        except Exception as exc:
            failure = f"{type(exc).__name__}: {exc}"
            print(f"BLOCKED/FAILED: {failure}", flush=True)
            for log in temp.rglob("*.log"):
                print(f"{log.name}: {log.read_text(errors='replace')[-1500:]}", flush=True)
        finally:
            for proc in reversed(processes):
                if proc.poll() is None:
                    proc.terminate()
            for proc in reversed(processes):
                try:
                    proc.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    proc.kill()
                    proc.wait()
            a.output.write_text(json.dumps({"scope": "local standalone fanout, not full XC_VM cluster",
                                            "duration_per_client_seconds": a.seconds,
                                            "setup_error": failure, "results": results, "failover": failover_result}, indent=2) + "\n")
    return 0 if failure is None and len(results) == len(a.counts) and all(r["pass"] for r in results) and (not a.failover or (failover_result and failover_result["pass"])) else 1


if __name__ == "__main__":
    raise SystemExit(main())
