CREATE TABLE tx_link_monitor_entry (
    url varchar(2048) DEFAULT '' NOT NULL,
    referrer varchar(2048) DEFAULT '' NOT NULL,
    user_agent varchar(512) DEFAULT '' NOT NULL,
    site_identifier varchar(255) DEFAULT '' NOT NULL,
    tstamp int(11) DEFAULT 0 NOT NULL,
    KEY url (url(255)),
    KEY site_identifier (site_identifier),
    KEY tstamp (tstamp)
);
