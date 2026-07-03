CREATE TABLE pf_visitors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id VARCHAR(100) NOT NULL UNIQUE,
    visitor_ip VARCHAR(64) NULL,
    country VARCHAR(100) NULL,
    city VARCHAR(100) NULL,
    device_type ENUM('desktop','mobile','tablet') NULL,
    browser VARCHAR(100) NULL,
    os VARCHAR(100) NULL,
    referrer VARCHAR(255) NULL,
    first_seen DATETIME NOT NULL,
    last_seen DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_session (session_id),
    INDEX idx_country (country)
);

CREATE TABLE pf_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    visitor_id BIGINT UNSIGNED NOT NULL,
    total_duration_seconds INT DEFAULT 0,
    max_scroll_percent INT DEFAULT 0,
    page_url VARCHAR(255) NULL,
    started_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    FOREIGN KEY (visitor_id)
        REFERENCES pf_visitors(id)
        ON DELETE CASCADE,
    INDEX idx_visitor (visitor_id)
);

CREATE TABLE pf_section_views (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    visitor_id BIGINT UNSIGNED NOT NULL,
    section_name VARCHAR(100) NOT NULL,
    duration_seconds INT DEFAULT 0,
    viewed_at DATETIME NOT NULL,
    FOREIGN KEY (visitor_id)
        REFERENCES pf_visitors(id)
        ON DELETE CASCADE,
    INDEX idx_visitor (visitor_id),
    INDEX idx_section (section_name)
);

CREATE TABLE pf_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    visitor_id BIGINT UNSIGNED NOT NULL,
    event_name VARCHAR(100) NOT NULL,
    event_value VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (visitor_id)
        REFERENCES pf_visitors(id)
        ON DELETE CASCADE,
    INDEX idx_event (event_name)
);


CREATE TABLE pf_project_views (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    visitor_id BIGINT UNSIGNED NOT NULL,
    project_name VARCHAR(255) NOT NULL,
    duration_seconds INT DEFAULT 0,
    viewed_at DATETIME NOT NULL,
    FOREIGN KEY (visitor_id)
        REFERENCES pf_visitors(id)
        ON DELETE CASCADE,
    INDEX idx_project (project_name),
    INDEX idx_visitor (visitor_id)
);



-pf_visitors: (id,session_id,visitor_ip,country,city,device_type,browser,os,referrer,first_seen,last_seen,created_at)
-pf_sessions:(id,visitor_id,total_duration_seconds,max_scroll_percent,page_url,started_at,ended_at)
-pf_section_views:(id,visitor_id,section_name,duration_seconds,viewed_at)
-pf_events:(id,visitor_id,event_name,event_value,created_at)
-pf_project_views:(id,visitor_id,project_name,duration_seconds,viewed_at)
