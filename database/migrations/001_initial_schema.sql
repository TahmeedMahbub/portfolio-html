-- =============================================================================
-- 001_initial_schema.sql: portfolio visitor analytics
--
-- MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4.
-- Apply with `php bin/migrate.php`, the web setup page, or by importing this
-- file in phpMyAdmin. All timestamps are stored in APP_TIMEZONE.
--
-- Relationships:
--   an_visitors 1─* an_sessions 1─* an_pageviews 1─* an_events
-- Deleting a visitor cascades to all of their sessions, pageviews and events.
-- =============================================================================

-- One row per browser (random id kept in localStorage, never derived from
-- device characteristics).
CREATE TABLE IF NOT EXISTS an_visitors (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    visitor_key          VARCHAR(64)     NOT NULL,
    first_seen           DATETIME        NOT NULL,
    last_seen            DATETIME        NOT NULL,
    session_count        INT UNSIGNED    NOT NULL DEFAULT 0,
    pageview_count       INT UNSIGNED    NOT NULL DEFAULT 0,
    total_active_seconds INT UNSIGNED    NOT NULL DEFAULT 0,
    first_channel        VARCHAR(16)     NULL,
    first_source         VARCHAR(191)    NULL,
    first_referrer       VARCHAR(1000)   NULL,
    last_country_code    CHAR(2)         NULL,
    last_country         VARCHAR(100)    NULL,
    last_city            VARCHAR(100)    NULL,
    last_device_type     VARCHAR(16)     NULL,
    last_browser         VARCHAR(64)     NULL,
    last_os              VARCHAR(64)     NULL,
    is_bot               TINYINT(1)      NOT NULL DEFAULT 0,
    label                VARCHAR(191)    NULL COMMENT 'Owner-assigned note, e.g. "Recruiter at X"',
    PRIMARY KEY (id),
    UNIQUE KEY uq_visitor_key (visitor_key),
    KEY idx_last_seen (last_seen),
    KEY idx_first_seen (first_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per visit. A visit continues across page loads until
-- TRACKING_SESSION_TIMEOUT minutes of inactivity.
-- Geo, device and source fields are snapshots taken at session start, kept on
-- the session row on purpose: dashboards group by them constantly and they
-- legitimately change between visits of the same visitor.
CREATE TABLE IF NOT EXISTS an_sessions (
    id                BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    session_key       VARCHAR(64)      NOT NULL,
    visitor_id        BIGINT UNSIGNED  NOT NULL,
    visit_number      INT UNSIGNED     NOT NULL DEFAULT 1,
    is_returning      TINYINT(1)       NOT NULL DEFAULT 0,
    started_at        DATETIME         NOT NULL,
    last_activity_at  DATETIME         NOT NULL,
    ended_at          DATETIME         NULL,
    duration_seconds  INT UNSIGNED     NOT NULL DEFAULT 0,
    active_seconds    INT UNSIGNED     NOT NULL DEFAULT 0,
    max_scroll        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    pageview_count    INT UNSIGNED     NOT NULL DEFAULT 0,
    event_count       INT UNSIGNED     NOT NULL DEFAULT 0,
    engaged           TINYINT(1)       NOT NULL DEFAULT 0 COMMENT '1 = not a bounce',
    landing_path      VARCHAR(500)     NULL,
    exit_path         VARCHAR(500)     NULL,
    -- traffic source
    referrer          VARCHAR(1000)    NULL,
    referrer_host     VARCHAR(191)     NULL,
    channel           VARCHAR(16)      NOT NULL DEFAULT 'direct',
    source            VARCHAR(191)     NULL,
    utm_source        VARCHAR(191)     NULL,
    utm_medium        VARCHAR(191)     NULL,
    utm_campaign      VARCHAR(191)     NULL,
    utm_term          VARCHAR(191)     NULL,
    utm_content       VARCHAR(191)     NULL,
    ref_param         VARCHAR(191)     NULL,
    -- network & location
    ip                VARCHAR(45)      NULL,
    hostname          VARCHAR(255)     NULL,
    country_code      CHAR(2)          NULL,
    country           VARCHAR(100)     NULL,
    region            VARCHAR(100)     NULL,
    city              VARCHAR(100)     NULL,
    zip               VARCHAR(20)      NULL,
    lat               DECIMAL(7,3)     NULL,
    lon               DECIMAL(7,3)     NULL,
    geo_timezone      VARCHAR(64)      NULL,
    isp               VARCHAR(191)     NULL,
    org               VARCHAR(191)     NULL,
    asn               VARCHAR(32)      NULL,
    is_mobile_network TINYINT(1)       NULL,
    is_proxy          TINYINT(1)       NULL,
    is_hosting        TINYINT(1)       NULL,
    geo_status        VARCHAR(8)       NOT NULL DEFAULT 'pending' COMMENT 'pending | ok | failed | skipped',
    -- browser & device
    user_agent        VARCHAR(1000)    NULL,
    browser           VARCHAR(64)      NULL,
    browser_version   VARCHAR(32)      NULL,
    os                VARCHAR(64)      NULL,
    os_version        VARCHAR(32)      NULL,
    device_type       VARCHAR(16)      NOT NULL DEFAULT 'desktop',
    device_model      VARCHAR(100)     NULL,
    in_app            VARCHAR(32)      NULL,
    is_bot            TINYINT(1)       NOT NULL DEFAULT 0,
    bot_reason        VARCHAR(100)     NULL,
    language          VARCHAR(35)      NULL,
    languages         VARCHAR(255)     NULL,
    accept_language   VARCHAR(255)     NULL,
    timezone          VARCHAR(64)      NULL,
    tz_offset         SMALLINT         NULL,
    screen_w          SMALLINT UNSIGNED NULL,
    screen_h          SMALLINT UNSIGNED NULL,
    viewport_w        SMALLINT UNSIGNED NULL,
    viewport_h        SMALLINT UNSIGNED NULL,
    dpr               DECIMAL(4,2)     NULL,
    color_depth       TINYINT UNSIGNED NULL,
    touch_points      TINYINT UNSIGNED NULL,
    cpu_cores         SMALLINT UNSIGNED NULL,
    device_memory     DECIMAL(5,2)     NULL,
    connection_type   VARCHAR(16)      NULL,
    downlink          DECIMAL(7,2)     NULL,
    rtt               INT UNSIGNED     NULL,
    save_data         TINYINT(1)       NULL,
    dark_mode         TINYINT(1)       NULL,
    reduced_motion    TINYINT(1)       NULL,
    do_not_track      TINYINT(1)       NULL,
    consent           VARCHAR(16)      NULL COMMENT 'not-required | granted',
    PRIMARY KEY (id),
    UNIQUE KEY uq_session_key (session_key),
    KEY idx_visitor (visitor_id, started_at),
    KEY idx_started (started_at, is_bot),
    KEY idx_activity (last_activity_at),
    KEY idx_channel (channel, started_at),
    KEY idx_country (country_code, started_at),
    KEY idx_geo_status (geo_status),
    CONSTRAINT fk_sessions_visitor FOREIGN KEY (visitor_id) REFERENCES an_visitors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per page load inside a session, with Web Vitals.
CREATE TABLE IF NOT EXISTS an_pageviews (
    id               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    session_id       BIGINT UNSIGNED  NOT NULL,
    visitor_id       BIGINT UNSIGNED  NOT NULL,
    pv_key           VARCHAR(32)      NOT NULL COMMENT 'client-generated, makes retries idempotent',
    path             VARCHAR(500)     NOT NULL,
    url              VARCHAR(1000)    NULL,
    title            VARCHAR(255)     NULL,
    hash             VARCHAR(191)     NULL,
    started_at       DATETIME         NOT NULL,
    last_activity_at DATETIME         NOT NULL,
    duration_seconds INT UNSIGNED     NOT NULL DEFAULT 0,
    active_seconds   INT UNSIGNED     NOT NULL DEFAULT 0,
    max_scroll       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ttfb_ms          INT UNSIGNED     NULL,
    fcp_ms           INT UNSIGNED     NULL,
    lcp_ms           INT UNSIGNED     NULL,
    inp_ms           INT UNSIGNED     NULL,
    cls              DECIMAL(7,4)     NULL,
    dom_ms           INT UNSIGNED     NULL,
    load_ms          INT UNSIGNED     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pageview (session_id, pv_key),
    KEY idx_started (started_at),
    KEY idx_path (path(191), started_at),
    KEY idx_visitor (visitor_id),
    CONSTRAINT fk_pageviews_session FOREIGN KEY (session_id) REFERENCES an_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Behaviour: section/project dwell time, clicks, copies, errors, custom events.
CREATE TABLE IF NOT EXISTS an_events (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id       BIGINT UNSIGNED NOT NULL,
    pageview_id      BIGINT UNSIGNED NOT NULL,
    visitor_id       BIGINT UNSIGNED NOT NULL,
    seq              INT UNSIGNED    NOT NULL COMMENT 'per-pageview sequence, makes retries idempotent',
    type             VARCHAR(32)     NOT NULL,
    name             VARCHAR(191)    NULL,
    value            VARCHAR(1000)   NULL,
    duration_seconds INT UNSIGNED    NULL,
    created_at       DATETIME        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_event (pageview_id, seq),
    KEY idx_session (session_id, id),
    KEY idx_type (type, created_at),
    KEY idx_type_name (type, name, created_at),
    KEY idx_created (created_at),
    KEY idx_visitor (visitor_id),
    CONSTRAINT fk_events_pageview FOREIGN KEY (pageview_id) REFERENCES an_pageviews (id) ON DELETE CASCADE,
    CONSTRAINT fk_events_session FOREIGN KEY (session_id) REFERENCES an_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Geolocation cache, keyed by HMAC(ip). ok = 0 marks a recent failed lookup.
CREATE TABLE IF NOT EXISTS an_ip_cache (
    ip_hash    CHAR(64)   NOT NULL,
    ok         TINYINT(1) NOT NULL DEFAULT 1,
    data       TEXT       NULL,
    fetched_at DATETIME   NOT NULL,
    PRIMARY KEY (ip_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fixed-window rate limiting (tracking endpoint, admin login).
CREATE TABLE IF NOT EXISTS an_rate_limits (
    scope        VARCHAR(32)  NOT NULL,
    subject_hash CHAR(64)     NOT NULL,
    window_start INT UNSIGNED NOT NULL,
    hits         INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (scope, subject_hash, window_start),
    KEY idx_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dashboard users. Passwords are stored with password_hash() (bcrypt/argon2).
CREATE TABLE IF NOT EXISTS an_admins (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username            VARCHAR(64)  NOT NULL,
    password_hash       VARCHAR(255) NOT NULL,
    created_at          DATETIME     NOT NULL,
    password_changed_at DATETIME     NOT NULL,
    last_login_at       DATETIME     NULL,
    last_login_ip       VARCHAR(45)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
