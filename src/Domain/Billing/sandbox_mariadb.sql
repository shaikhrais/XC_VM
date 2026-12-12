-- Sandbox-only schema, run only in the separately approved test database.
CREATE TABLE IF NOT EXISTS sandbox_plans (
 id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 payload LONGTEXT NOT NULL CHECK (JSON_VALID(payload))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS sandbox_subscriptions (
 id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 account_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 plan_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 KEY sandbox_account_idx(account_id),
 FOREIGN KEY(plan_id) REFERENCES sandbox_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS sandbox_commands (
 seq BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 subscription_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 kind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL CHECK(kind IN ('event','cancel')),
 event_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
 payload LONGTEXT NOT NULL CHECK(JSON_VALID(payload)),
 KEY sandbox_command_order(subscription_id,seq),
 FOREIGN KEY(subscription_id) REFERENCES sandbox_subscriptions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS sandbox_claims (
 kind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL CHECK(kind IN ('invoice','refund')),
 identifier VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 subscription_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY(kind,identifier),
 FOREIGN KEY(subscription_id) REFERENCES sandbox_subscriptions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS sandbox_tickets (
 id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 subscription_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 subject VARCHAR(160) NOT NULL,
 message TEXT NOT NULL,
 status VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL CHECK(status IN ('open','in-progress','resolved')),
 created_at BIGINT UNSIGNED NOT NULL,
 KEY sandbox_ticket_subscription(subscription_id,created_at),
 FOREIGN KEY(subscription_id) REFERENCES sandbox_subscriptions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
