# RayMT Windows 11 private test lab

This is a reproducible local regression lab based on the CI-validated Phase 5 commit `468a66024a2fef707560b875bd133b14948b92b9`. It does not install or expose a licensed XC_VM panel, change existing Windows networking, or use real customer data. The later integration candidate has a native compatibility regression and must not be deployed as if validated.

## Windows prerequisites

On RayMT, open PowerShell as administrator. Check `wsl --status` and `wsl --list --verbose`. If WSL is not installed, run `wsl --install -d Ubuntu-24.04` and restart if prompted. If Ubuntu 24.04 already contains work or services, use a separate fresh test distro/VM instead of reusing it. Confirm WSL version 2. Open the Ubuntu terminal and finish its normal user setup.

In that dedicated Ubuntu terminal (not as root):

```bash
sudo apt-get update && sudo apt-get install -y git
git clone --branch lab/raymt-windows11 --single-branch https://github.com/shaikhrais/XC_VM.git raymt-xcvm-lab
cd raymt-xcvm-lab
bash tools/iptv_capacity/raymt-local-test.sh --prepare
```

If the repo is private, use the normal authorized GitHub sign-in/clone flow. No secrets belong in chat or source control. The script installs standard Ubuntu test dependencies; it runs local simulation, Redis concurrency and controlled Redis failure checks, billing and recovery sandbox regressions, and generates static admin/customer/business previews using fictional data. Redis uses loopback only and is stopped after testing. Outputs live in a new test directory under the Linux home directory. Open the HTML files via Windows Explorer (`explorer.exe .` from the reported preview directory) to review them. No domain or port forwarding is needed.

## What is still required for the actual panel

The native XC_VM installer is Linux/systemd-oriented, and WSL2 is not a documented production target. Use a dedicated Ubuntu 24.04 VM with sufficient RAM (upstream recommends 16–32 GB for server sizing), a verified source/release build, a private network, and an actual snapshot before installing the native panel. A single-server baseline needs no activation key; legitimate activation is needed for supported native load balancer/fanout features. The lab script does not attempt activation or modify vendor licensing. Actual MariaDB 11.4, native MAIN/LB setup, provider sandbox, and multi-host failover are separate gates; simulated nodes cannot establish WAN throughput. Keep Windows firewall protections and do not expose Redis or MariaDB.

Rollback: the existing `rollback/phase-5-ci-validated` branch remains unchanged; the lab branch is separate. Stop WSL normally after work; do not unregister any distro that contains data. Git rollback is not a database or VM restore.
