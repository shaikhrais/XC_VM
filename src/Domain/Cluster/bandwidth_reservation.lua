-- SPDX-License-Identifier: AGPL-3.0-only
-- Isolated dry-run ledger. All workers use the same Redis key; every operation
-- executes atomically. No authorization is granted by this script.
local op = ARGV[1]
local p = cjson.decode(ARGV[2] or '{}')
local now = tonumber(redis.call('TIME')[1])
if redis.call('HLEN', KEYS[1]) > 10000 then return redis.error_reply('ERR isolated ledger capacity exceeded') end
local rows = redis.call('HGETALL', KEYS[1])
local pending = {}
for i = 1, #rows, 2 do
    local r = cjson.decode(rows[i+1])
    if r.expires <= now then
        redis.call('HDEL', KEYS[1], rows[i])
    else
        pending[rows[i]] = r
    end
end
if op == 'release' then
    return cjson.encode(redis.call('HDEL', KEYS[1], p.session) == 1)
end
if op == 'summary' then
    local totals = {}
    for _, r in pairs(pending) do
        local t = totals[r.node] or {kbps=0, connections=0}
        t.kbps = t.kbps + r.kbps
        t.connections = t.connections + 1
        totals[r.node] = t
    end
    return cjson.encode(totals)
end
if op ~= 'reserve' then return redis.error_reply('ERR invalid operation') end
local old = pending[p.session]
if old and (old.feed ~= p.feed or old.kbps ~= p.kbps) then
    return redis.error_reply('ERR session payload mismatch')
end
local eligible = {}
for _, id in ipairs(p.eligible) do eligible[id] = true end
local loads = {}
for session, r in pairs(pending) do
    if session ~= p.session then
        local t = loads[r.node] or {kbps=0, count=0}
        t.kbps = t.kbps + r.kbps
        t.count = t.count + 1
        loads[r.node] = t
    end
end
local best = nil
local current = nil
for _, n in ipairs(p.nodes) do
    local t = loads[n.id] or {kbps=0, count=0}
    local budget = math.floor(n.uploadKbps * p.usablePercent / 100)
    local projected = n.egressKbps + t.kbps + p.kbps
    if eligible[n.id] and n.online == true and n.observedAt <= now
       and now - n.observedAt <= p.maxAgeSeconds and n.cpuPercent < p.cpuLimit
       and n.connections + t.count < n.maxConnections and budget > 0
       and projected <= budget then
        local shared = false
        for _, f in ipairs(n.feeds) do if f == p.feed then shared = true end end
        local c = {node=n.id, utilization=projected/budget, shared=shared}
        if old and old.node == n.id then current = c end
        if not best or c.utilization < best.utilization
           or (c.utilization == best.utilization and c.shared and not best.shared)
           or (c.utilization == best.utilization and c.shared == best.shared and c.node < best.node) then
            best = c
        end
    end
end
if current then
    return cjson.encode({node=old.node,kbps=old.kbps,expires=old.expires})
end
if old then redis.call('HDEL', KEYS[1], p.session) end
if not best or redis.call('HLEN', KEYS[1]) >= 10000 then return 'null' end
local reservation = {node=best.node,feed=p.feed,kbps=p.kbps,expires=now+p.ttlSeconds}
redis.call('HSET', KEYS[1], p.session, cjson.encode(reservation))
return cjson.encode({node=reservation.node,kbps=reservation.kbps,expires=reservation.expires})
