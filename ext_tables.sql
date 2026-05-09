CREATE TABLE tx_link_monitor_entry (
    uid int(11) NOT NULL AUTO_INCREMENT,
    pid int(11) DEFAULT 0 NOT NULL,
    url varchar(2048) DEFAULT '' NOT NULL,
    referrer varchar(2048) DEFAULT '' NOT NULL,
    user_agent varchar(512) DEFAULT '' NOT NULL,
    user_agent_category smallint(5) unsigned DEFAULT 0 NOT NULL,
    is_bot tinyint(1) DEFAULT 0 NOT NULL,
    site_identifier varchar(255) DEFAULT '' NOT NULL,
    tstamp int(11) DEFAULT 0 NOT NULL,
    status tinyint(1) DEFAULT 0 NOT NULL,
    PRIMARY KEY (uid),
    KEY url (url(255)),
    KEY site_identifier (site_identifier),
    KEY tstamp (tstamp),
    KEY status (status),
    KEY is_bot (is_bot)
);
