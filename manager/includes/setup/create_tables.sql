-- MODX Database Script for New/Upgrade Installations
-- MODX was created By Raymond Irving - Nov 2004

CREATE TABLE IF NOT EXISTS `{PREFIX}active_users`
(
    `internalKey` int(9)      NOT NULL DEFAULT '0',
    `username`    varchar(50) NOT NULL DEFAULT '',
    `lasthit`     int(20)     NOT NULL DEFAULT '0',
    `id`          int(10)     NOT NULL DEFAULT '0',
    `action`      varchar(10) NOT NULL DEFAULT '',
    `ip`          varchar(50) NOT NULL DEFAULT '',
    PRIMARY KEY (`internalKey`)
) {TABLE_OPTION} COMMENT ='Contains data about active users.';

CREATE TABLE IF NOT EXISTS `{PREFIX}categories`
(
    `id`       int(11)     NOT NULL AUTO_INCREMENT,
    `category` varchar(45) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Categories to be used snippets,tv,chunks, etc';

CREATE TABLE IF NOT EXISTS `{PREFIX}document_groups`
(
    `id`             int(10) NOT NULL AUTO_INCREMENT,
    `document_group` int(10) NOT NULL DEFAULT '0',
    `document`       int(10) NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`),
    KEY `document` (`document`),
    KEY `document_group` (`document_group`)
) {TABLE_OPTION} COMMENT ='Contains data used for access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}documentgroup_names`
(
    `id`               int(10)      NOT NULL AUTO_INCREMENT,
    `name`             varchar(191) NOT NULL DEFAULT '',
    `private_memgroup` tinyint(4)   NOT NULL DEFAULT '0' COMMENT 'determine whether the document group is private to manager users',
    `private_webgroup` tinyint(4)   NOT NULL DEFAULT '0' COMMENT 'determines whether the document is private to web users',
    PRIMARY KEY (`id`),
    UNIQUE KEY `name` (`name`)
) {TABLE_OPTION} COMMENT ='Contains data used for access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}element_trash`
(
    `id`         int(10)     NOT NULL AUTO_INCREMENT,
    `type`       varchar(20) NOT NULL DEFAULT '' COMMENT 'snippet, chunk, plugin, module, template, tmplvar',
    `element_id` int(10)     NOT NULL DEFAULT '0' COMMENT 'id in the original table',
    `name`       varchar(50) NOT NULL DEFAULT '',
    `data`       longtext    NOT NULL COMMENT 'Original row (JSON)',
    `deletedon`  int(20)     NOT NULL DEFAULT '0',
    `deletedby`  int(10)     NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`),
    KEY `idx_element` (`type`, `element_id`)
) {TABLE_OPTION} COMMENT ='Deleted elements.';

CREATE TABLE IF NOT EXISTS `{PREFIX}element_trash_relations`
(
    `id`         int(10)     NOT NULL AUTO_INCREMENT,
    `trash_id`   int(10)     NOT NULL DEFAULT '0',
    `table_name` varchar(64) NOT NULL DEFAULT '' COMMENT 'Table name without prefix',
    `data`       longtext    NOT NULL COMMENT 'Related row (JSON)',
    PRIMARY KEY (`id`),
    KEY `idx_trash` (`trash_id`)
) {TABLE_OPTION} COMMENT ='Related rows of deleted elements.';

CREATE TABLE IF NOT EXISTS `{PREFIX}manager_log`
(
    `id`          int(10)      NOT NULL AUTO_INCREMENT,
    `timestamp`   int(20)      NOT NULL DEFAULT '0',
    `internalKey` int(10)      NOT NULL DEFAULT '0',
    `username`    varchar(255)          DEFAULT NULL,
    `action`      int(10)      NOT NULL DEFAULT '0',
    `itemid`      varchar(10)           DEFAULT '0',
    `itemname`    varchar(255)          DEFAULT NULL,
    `message`     varchar(255) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`),
    KEY `action_time` (`action`, `timestamp`)
) {TABLE_OPTION} COMMENT ='Contains a record of user interaction.';

CREATE TABLE IF NOT EXISTS `{PREFIX}manager_login_log`
(
    `id`          int(10)      NOT NULL AUTO_INCREMENT,
    `internalKey` int(10)      NOT NULL DEFAULT '0',
    `username`    varchar(255) NOT NULL DEFAULT '',
    `logged_at`   int(20)      NOT NULL DEFAULT '0',
    `ip`          varchar(45)  NOT NULL DEFAULT '',
    `user_agent`  varchar(255) NOT NULL DEFAULT '',
    `result`      varchar(10)  NOT NULL DEFAULT '',
    `reason`      varchar(32)  NOT NULL DEFAULT '',
    PRIMARY KEY (`id`),
    KEY `logged_at` (`logged_at`),
    KEY `user_ip` (`internalKey`, `ip`),
    KEY `ip` (`ip`)
) {TABLE_OPTION} COMMENT ='Contains a record of each manager login attempt.';

CREATE TABLE IF NOT EXISTS `{PREFIX}manager_api_tokens`
(
    `id`             int(10)      NOT NULL AUTO_INCREMENT,
    `internalKey`    int(10)      NOT NULL DEFAULT '0',
    `name`           varchar(100) NOT NULL DEFAULT '',
    `selector`       char(24)     NOT NULL DEFAULT '',
    `validator_hash` char(64)     NOT NULL DEFAULT '',
    `created_at`     int(20)      NOT NULL DEFAULT '0',
    `last_used_at`   int(20)      NOT NULL DEFAULT '0',
    `expires_at`     int(20)      NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`),
    UNIQUE KEY `selector` (`selector`),
    KEY `internalKey` (`internalKey`)
) {TABLE_OPTION} COMMENT ='Contains hashed tokens that let external programs use the API.';

CREATE TABLE IF NOT EXISTS `{PREFIX}manager_login_tokens`
(
    `id`                  int(10)      NOT NULL AUTO_INCREMENT,
    `internalKey`         int(10)      NOT NULL DEFAULT '0',
    `selector`            char(24)     NOT NULL DEFAULT '',
    `validator_hash`      char(64)     NOT NULL DEFAULT '',
    `prev_validator_hash` char(64)     NOT NULL DEFAULT '',
    `rotated_at`          int(20)      NOT NULL DEFAULT '0',
    `created_at`          int(20)      NOT NULL DEFAULT '0',
    `last_used_at`        int(20)      NOT NULL DEFAULT '0',
    `expires_at`          int(20)      NOT NULL DEFAULT '0',
    `ip`                  varchar(45)  NOT NULL DEFAULT '',
    `user_agent`          varchar(255) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`),
    UNIQUE KEY `selector` (`selector`),
    KEY `internalKey` (`internalKey`),
    KEY `expires_at` (`expires_at`)
) {TABLE_OPTION} COMMENT ='Contains hashed tokens that keep a manager user logged in.';

CREATE TABLE IF NOT EXISTS `{PREFIX}manager_users`
(
    `id`       int(10)      NOT NULL AUTO_INCREMENT,
    `username` varchar(100) NOT NULL DEFAULT '',
    `password` varchar(100) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`),
    UNIQUE KEY `username` (`username`)
) {TABLE_OPTION} COMMENT ='Contains login information for backend users.';

CREATE TABLE IF NOT EXISTS `{PREFIX}member_groups`
(
    `id`         int(10) NOT NULL AUTO_INCREMENT,
    `user_group` int(10) NOT NULL DEFAULT '0',
    `member`     int(10) NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`),
    UNIQUE KEY `ix_group_member` (`user_group`, `member`)
) {TABLE_OPTION} COMMENT ='Contains data used for access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}membergroup_access`
(
    `id`            int(10) NOT NULL AUTO_INCREMENT,
    `membergroup`   int(10) NOT NULL DEFAULT '0',
    `documentgroup` int(10) NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains data used for access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}membergroup_names`
(
    `id`   int(10)      NOT NULL AUTO_INCREMENT,
    `name` varchar(191) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`),
    UNIQUE KEY `name` (`name`)
) {TABLE_OPTION} COMMENT ='Contains data used for access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_content`
(
    `id`              int(10)      NOT NULL AUTO_INCREMENT,
    `type`            varchar(20)  NOT NULL DEFAULT 'document',
    `contentType`     varchar(50)  NOT NULL DEFAULT 'text/html',
    `pagetitle`       varchar(255) NOT NULL DEFAULT '',
    `longtitle`       varchar(255) NOT NULL DEFAULT '',
    `description`     varchar(255) NOT NULL DEFAULT '',
    `alias`           varchar(245)          DEFAULT '',
    `link_attributes` varchar(255) NOT NULL DEFAULT '' COMMENT 'Link attriubtes',
    `published`       int(1)       NOT NULL DEFAULT '0',
    `pub_date`        int(20)      NOT NULL DEFAULT '0',
    `unpub_date`      int(20)      NOT NULL DEFAULT '0',
    `parent`          int(10)      NOT NULL DEFAULT '0',
    `isfolder`        int(1)       NOT NULL DEFAULT '0',
    `introtext`       text COMMENT 'Used to provide quick summary of the document',
    `content`         mediumtext,
    `richtext`        tinyint(1)   NOT NULL DEFAULT '1',
    `template`        int(10)      NOT NULL DEFAULT '0',
    `menuindex`       int(10)      NOT NULL DEFAULT '0',
    `searchable`      int(1)       NOT NULL DEFAULT '1',
    `cacheable`       int(1)       NOT NULL DEFAULT '1',
    `createdby`       int(10)      NOT NULL DEFAULT '0',
    `createdon`       int(20)      NOT NULL DEFAULT '0',
    `editedby`        int(10)      NOT NULL DEFAULT '0',
    `editedon`        int(20)      NOT NULL DEFAULT '0',
    `deleted`         int(1)       NOT NULL DEFAULT '0',
    `deletedon`       int(20)      NOT NULL DEFAULT '0',
    `deletedby`       int(10)      NOT NULL DEFAULT '0',
    `publishedon`     int(20)      NOT NULL DEFAULT '0' COMMENT 'Date the document was published',
    `publishedby`     int(10)      NOT NULL DEFAULT '0' COMMENT 'ID of user who published the document',
    `menutitle`       varchar(255) NOT NULL DEFAULT '' COMMENT 'Menu title',
    `donthit`         tinyint(1)   NOT NULL DEFAULT '0' COMMENT 'Disable page hit count',
    `privateweb`      tinyint(1)   NOT NULL DEFAULT '0' COMMENT 'Private web document',
    `privatemgr`      tinyint(1)   NOT NULL DEFAULT '0' COMMENT 'Private manager document',
    `content_dispo`   tinyint(1)   NOT NULL DEFAULT '0' COMMENT '0-inline, 1-attachment',
    `hidemenu`        tinyint(1)   NOT NULL DEFAULT '0' COMMENT 'Hide document from menu',
    `alias_visible`   INT(2)       NOT NULL DEFAULT '1',
    PRIMARY KEY (`id`),
    KEY `parent` (`parent`),
    KEY `aliasidx` (`alias`),
    KEY `typeidx` (`type`)
) {TABLE_OPTION} COMMENT ='Contains the site document tree.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_htmlsnippets`
(
    `id`          int(10)      NOT NULL AUTO_INCREMENT,
    `name`        varchar(50)  NOT NULL DEFAULT '',
    `description` varchar(255) NOT NULL DEFAULT 'Chunk',
    `published`   int(1)       NOT NULL DEFAULT '1',
    `pub_date`    int(20)      NOT NULL DEFAULT '0',
    `unpub_date`  int(20)      NOT NULL DEFAULT '0',
    `editor_type` int(11)      NOT NULL DEFAULT '0' COMMENT '0-plain text,1-rich text,2-code editor',
    `category`    int(11)      NOT NULL DEFAULT '0' COMMENT 'category id',
    `cache_type`  tinyint(1)   NOT NULL DEFAULT '0' COMMENT 'Cache option',
    `snippet`     mediumtext,
    `manifest_path` varchar(255) NULL DEFAULT NULL COMMENT 'Path of manifest.json from the site root',
    `body_source`   varchar(8) NOT NULL DEFAULT 'db' COMMENT 'file: the body is managed in a file',
    `body_hash`     char(40)     NOT NULL DEFAULT '' COMMENT 'sha1 of the body file at the last sync',
    `version`     varchar(64)  NOT NULL DEFAULT '' COMMENT 'Version of the definition when the row was registered',
    `createdon`   int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time the row was created (0: unknown)',
    `editedon`    int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time a user last changed the row (0: unknown)',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains the site chunks.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_modules`
(
    `id`                  int(11)      NOT NULL AUTO_INCREMENT,
    `name`                varchar(50)  NOT NULL DEFAULT '',
    `description`         varchar(255) NOT NULL DEFAULT '0',
    `editor_type`         int(11)      NOT NULL DEFAULT '0' COMMENT '0-plain text,1-rich text,2-code editor',
    `disabled`            tinyint(4)   NOT NULL DEFAULT '0',
    `category`            int(11)      NOT NULL DEFAULT '0' COMMENT 'category id',
    `wrap`                tinyint(4)   NOT NULL DEFAULT '0',
    `icon`                varchar(255) NOT NULL DEFAULT '' COMMENT 'url to module icon',
    `enable_resource`     tinyint(4)   NOT NULL DEFAULT '0' COMMENT 'enables the resource file feature',
    `resourcefile`        varchar(255) NOT NULL DEFAULT '' COMMENT 'a physical link to a resource file',
    `createdon`           int(11)      NOT NULL DEFAULT '0',
    `editedon`            int(11)      NOT NULL DEFAULT '0',
    `guid`                varchar(32)  NOT NULL DEFAULT '' COMMENT 'globally unique identifier',
    `enable_sharedparams` tinyint(4)   NOT NULL DEFAULT '0',
    `properties`          text,
    `modulecode`          mediumtext COMMENT 'module boot up code',
    `manifest_path` varchar(255) NULL DEFAULT NULL COMMENT 'Path of manifest.json from the site root',
    `body_source`   varchar(8) NOT NULL DEFAULT 'db' COMMENT 'file: run the bundled file',
    `body_hash`     char(40)     NOT NULL DEFAULT '' COMMENT 'sha1 of the body file at the last sync',
    `version`     varchar(64)  NOT NULL DEFAULT '' COMMENT 'Version of the definition when the row was registered',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Site Modules';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_module_depobj`
(
    `id`       integer    NOT NULL AUTO_INCREMENT,
    `module`   integer    NOT NULL DEFAULT 0,
    `resource` integer    NOT NULL DEFAULT 0,
    `type`     integer(2) NOT NULL DEFAULT 0 COMMENT '10-chunks, 20-docs, 30-plugins, 40-snips, 50-tpls, 60-tvs',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Module Dependencies';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_module_access`
(
    `id`        integer UNSIGNED NOT NULL AUTO_INCREMENT,
    `module`    integer          NOT NULL DEFAULT 0,
    `usergroup` integer          NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Module users group access permission';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_plugins`
(
    `id`          int(10)      NOT NULL AUTO_INCREMENT,
    `name`        varchar(50)  NOT NULL DEFAULT '',
    `description` varchar(255) NOT NULL DEFAULT 'Plugin',
    `editor_type` int(11)      NOT NULL DEFAULT '0' COMMENT '0-plain text,1-rich text,2-code editor',
    `category`    int(11)      NOT NULL DEFAULT '0' COMMENT 'category id',
    `cache_type`  tinyint(1)   NOT NULL DEFAULT '0' COMMENT 'Cache option',
    `plugincode`  mediumtext,
    `properties`  text COMMENT 'Default Properties',
    `error_reporting` varchar(8) NOT NULL DEFAULT 'inherit' COMMENT 'PHP error level override',
    `disabled`    tinyint(4)   NOT NULL DEFAULT '0' COMMENT 'Disables the plugin',
    `moduleguid`  varchar(32)  NOT NULL DEFAULT '' COMMENT 'GUID of module from which to import shared parameters',
    `manifest_path` varchar(255) NULL DEFAULT NULL COMMENT 'Path of manifest.json from the site root',
    `body_source`   varchar(8) NOT NULL DEFAULT 'db' COMMENT 'file: run the bundled file',
    `body_hash`     char(40)     NOT NULL DEFAULT '' COMMENT 'sha1 of the body file at the last sync',
    `version`     varchar(64)  NOT NULL DEFAULT '' COMMENT 'Version of the definition when the row was registered',
    `createdon`   int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time the row was created (0: unknown)',
    `editedon`    int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time a user last changed the row (0: unknown)',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains the site plugins.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_plugin_events`
(
    `pluginid` int(10) NOT NULL,
    `evtid`    int(10) NOT NULL DEFAULT '0',
    `priority` int(10) NOT NULL DEFAULT '0' COMMENT 'determines plugin run order',
    PRIMARY KEY (`pluginid`, `evtid`)
) {TABLE_OPTION} COMMENT ='Links to system events';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_snippets`
(
    `id`          int(10)      NOT NULL AUTO_INCREMENT,
    `name`        varchar(50)  NOT NULL DEFAULT '',
    `description` varchar(255) NOT NULL DEFAULT 'Snippet',
    `editor_type` int(11)      NOT NULL DEFAULT '0' COMMENT '0-plain text,1-rich text,2-code editor',
    `category`    int(11)      NOT NULL DEFAULT '0' COMMENT 'category id',
    `cache_type`  tinyint(1)   NOT NULL DEFAULT '0' COMMENT 'Cache option',
    `snippet`     mediumtext,
    `properties`  text COMMENT 'Default Properties',
    `error_reporting` varchar(8) NOT NULL DEFAULT 'inherit' COMMENT 'PHP error level override',
    `moduleguid`  varchar(32)  NOT NULL DEFAULT '' COMMENT 'GUID of module from which to import shared parameters',
    `manifest_path` varchar(255) NULL DEFAULT NULL COMMENT 'Path of manifest.json from the site root',
    `body_source`   varchar(8) NOT NULL DEFAULT 'db' COMMENT 'file: run the bundled file',
    `body_hash`     char(40)     NOT NULL DEFAULT '' COMMENT 'sha1 of the body file at the last sync',
    `version`     varchar(64)  NOT NULL DEFAULT '' COMMENT 'Version of the definition when the row was registered',
    `createdon`   int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time the row was created (0: unknown)',
    `editedon`    int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time a user last changed the row (0: unknown)',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains the site snippets.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_templates`
(
    `id`            int(10)      NOT NULL AUTO_INCREMENT,
    `templatename`  varchar(50)  NOT NULL DEFAULT '',
    `description`   varchar(255) NOT NULL DEFAULT 'Template',
    `editor_type`   int(11)      NOT NULL DEFAULT '0' COMMENT '0-plain text,1-rich text,2-code editor',
    `category`      int(11)      NOT NULL DEFAULT '0' COMMENT 'category id',
    `icon`          varchar(255) NOT NULL DEFAULT '' COMMENT 'url to icon file',
    `template_type` int(11)      NOT NULL DEFAULT '0' COMMENT '0-page,1-content',
    `content`       mediumtext   NOT NULL,
    `parent`        int(10)      NOT NULL DEFAULT '0',
    `manifest_path` varchar(255) NULL DEFAULT NULL COMMENT 'Path of manifest.json from the site root',
    `body_source`   varchar(8) NOT NULL DEFAULT 'db' COMMENT 'file: the body is managed in a file',
    `body_hash`     char(40)     NOT NULL DEFAULT '' COMMENT 'sha1 of the body file at the last sync',
    `version`     varchar(64)  NOT NULL DEFAULT '' COMMENT 'Version of the definition when the row was registered',
    `createdon`   int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time the row was created (0: unknown)',
    `editedon`    int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time a user last changed the row (0: unknown)',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains the site templates.';

CREATE TABLE IF NOT EXISTS `{PREFIX}system_eventnames`
(
    `id`        int(10)     NOT NULL AUTO_INCREMENT,
    `name`      varchar(50) NOT NULL DEFAULT '',
    `service`   tinyint(4)  NOT NULL DEFAULT '0' COMMENT 'System Service number',
    `groupname` varchar(20) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='System Event Names.';

CREATE TABLE IF NOT EXISTS `{PREFIX}system_settings`
(
    `setting_name`  varchar(50) NOT NULL DEFAULT '',
    `setting_value` text,
    PRIMARY KEY (`setting_name`)
) {TABLE_OPTION} COMMENT ='Contains Content Manager settings.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_tmplvar_access`
(
    `id`            int(10) NOT NULL AUTO_INCREMENT,
    `tmplvarid`     int(10) NOT NULL DEFAULT '0',
    `documentgroup` int(10) NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains data used for template variable access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_tmplvar_contentvalues`
(
    `id`        int(11) NOT NULL AUTO_INCREMENT,
    `tmplvarid` int(10) NOT NULL DEFAULT '0' COMMENT 'Template Variable id',
    `contentid` int(10) NOT NULL DEFAULT '0' COMMENT 'Site Content Id',
    `value`     mediumtext,
    PRIMARY KEY (`id`),
    KEY `idx_tmplvarid` (`tmplvarid`),
    KEY `idx_id` (`contentid`)
) {TABLE_OPTION} COMMENT ='Site Template Variables Content Values Link Table';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_tmplvar_templates`
(
    `tmplvarid`  int(10) NOT NULL DEFAULT '0' COMMENT 'Template Variable id',
    `templateid` int(11) NOT NULL DEFAULT '0',
    `rank`       int(11) NOT NULL DEFAULT '0',
    PRIMARY KEY (`tmplvarid`, `templateid`)
) {TABLE_OPTION} COMMENT ='Site Template Variables Templates Link Table';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_tmplvars`
(
    `id`             int(11)      NOT NULL AUTO_INCREMENT,
    `type`           varchar(20)  NOT NULL DEFAULT '',
    `name`           varchar(50)  NOT NULL DEFAULT '',
    `caption`        varchar(80)  NOT NULL DEFAULT '',
    `description`    varchar(255) NOT NULL DEFAULT '',
    `editor_type`    int(11)      NOT NULL DEFAULT '0' COMMENT '0-plain text,1-rich text,2-code editor',
    `category`       int(11)      NOT NULL DEFAULT '0' COMMENT 'category id',
    `elements`       text,
    `rank`           int(11)      NOT NULL DEFAULT '0',
    `display`        varchar(20)  NOT NULL DEFAULT '' COMMENT 'Display Control',
    `display_params` text COMMENT 'Display Control Properties',
    `default_text`   text,
    `manifest_path` varchar(255) NULL DEFAULT NULL COMMENT 'Path of manifest.json from the site root',
    `version`     varchar(64)  NOT NULL DEFAULT '' COMMENT 'Version of the definition when the row was registered',
    `createdon`   int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time the row was created (0: unknown)',
    `editedon`    int(11)      NOT NULL DEFAULT '0' COMMENT 'Unix time a user last changed the row (0: unknown)',
    PRIMARY KEY (`id`),
    KEY `indx_rank` (`rank`)
) {TABLE_OPTION} COMMENT ='Site Template Variables';

CREATE TABLE IF NOT EXISTS `{PREFIX}user_attributes`
(
    `id`               int(10)      NOT NULL AUTO_INCREMENT,
    `internalKey`      int(10)      NOT NULL DEFAULT '0',
    `fullname`         varchar(100) NOT NULL DEFAULT '',
    `role`             int(10)      NOT NULL DEFAULT '0',
    `email`            varchar(100) NOT NULL DEFAULT '',
    `phone`            varchar(100) NOT NULL DEFAULT '',
    `mobilephone`      varchar(100) NOT NULL DEFAULT '',
    `blocked`          int(1)       NOT NULL DEFAULT '0',
    `blockeduntil`     int(11)      NOT NULL DEFAULT '0',
    `blockedafter`     int(11)      NOT NULL DEFAULT '0',
    `logincount`       int(11)      NOT NULL DEFAULT '0',
    `lastlogin`        int(11)      NOT NULL DEFAULT '0',
    `thislogin`        int(11)      NOT NULL DEFAULT '0',
    `failedlogincount` int(10)      NOT NULL DEFAULT '0',
    `sessionid`        varchar(100) NOT NULL DEFAULT '',
    `dob`              int(10)      NOT NULL DEFAULT '0',
    `gender`           int(1)       NOT NULL DEFAULT '0' COMMENT '0 - unknown, 1 - Male 2 - female 3 - other',
    `country`          varchar(5)   NOT NULL DEFAULT '',
    `street`           varchar(255) NOT NULL DEFAULT '',
    `city`             varchar(255) NOT NULL DEFAULT '',
    `state`            varchar(25)  NOT NULL DEFAULT '',
    `zip`              varchar(25)  NOT NULL DEFAULT '',
    `fax`              varchar(100) NOT NULL DEFAULT '',
    `photo`            varchar(255) NOT NULL DEFAULT '' COMMENT 'link to photo',
    `comment`          text,
    PRIMARY KEY (`id`),
    KEY `userid` (`internalKey`)
) {TABLE_OPTION} COMMENT ='Contains information about the backend users.';

CREATE TABLE IF NOT EXISTS `{PREFIX}user_roles`
(
    `id`                     int(10)      NOT NULL AUTO_INCREMENT,
    `name`                   varchar(50)  NOT NULL DEFAULT '',
    `description`            varchar(255) NOT NULL DEFAULT '',
    `frames`                 int(1)       NOT NULL DEFAULT '0',
    `home`                   int(1)       NOT NULL DEFAULT '0',
    `view_document`          int(1)       NOT NULL DEFAULT '0',
    `new_document`           int(1)       NOT NULL DEFAULT '0',
    `save_document`          int(1)       NOT NULL DEFAULT '0',
    `move_document`          int(1)       NOT NULL DEFAULT '0',
    `publish_document`       int(1)       NOT NULL DEFAULT '0',
    `delete_document`        int(1)       NOT NULL DEFAULT '0',
    `empty_trash`            int(1)       NOT NULL DEFAULT '0',
    `action_ok`              int(1)       NOT NULL DEFAULT '0',
    `logout`                 int(1)       NOT NULL DEFAULT '0',
    `help`                   int(1)       NOT NULL DEFAULT '0',
    `new_user`               int(1)       NOT NULL DEFAULT '0',
    `edit_user`              int(1)       NOT NULL DEFAULT '0',
    `logs`                   int(1)       NOT NULL DEFAULT '0',
    `edit_parser`            int(1)       NOT NULL DEFAULT '0',
    `save_parser`            int(1)       NOT NULL DEFAULT '0',
    `edit_template`          int(1)       NOT NULL DEFAULT '0',
    `settings`               int(1)       NOT NULL DEFAULT '0',
    `credits`                int(1)       NOT NULL DEFAULT '0',
    `new_template`           int(1)       NOT NULL DEFAULT '0',
    `save_template`          int(1)       NOT NULL DEFAULT '0',
    `delete_template`        int(1)       NOT NULL DEFAULT '0',
    `edit_snippet`           int(1)       NOT NULL DEFAULT '0',
    `new_snippet`            int(1)       NOT NULL DEFAULT '0',
    `save_snippet`           int(1)       NOT NULL DEFAULT '0',
    `delete_snippet`         int(1)       NOT NULL DEFAULT '0',
    `edit_chunk`             int(1)       NOT NULL DEFAULT '0',
    `new_chunk`              int(1)       NOT NULL DEFAULT '0',
    `save_chunk`             int(1)       NOT NULL DEFAULT '0',
    `delete_chunk`           int(1)       NOT NULL DEFAULT '0',
    `empty_cache`            int(1)       NOT NULL DEFAULT '0',
    `edit_document`          int(1)       NOT NULL DEFAULT '0',
    `change_password`        int(1)       NOT NULL DEFAULT '0',
    `error_dialog`           int(1)       NOT NULL DEFAULT '0',
    `about`                  int(1)       NOT NULL DEFAULT '0',
    `file_manager`           int(1)       NOT NULL DEFAULT '0',
    `file_upload`            int(1)       NOT NULL DEFAULT '0',
    `file_edit`              int(1)       NOT NULL DEFAULT '0',
    `save_user`              int(1)       NOT NULL DEFAULT '0',
    `delete_user`            int(1)       NOT NULL DEFAULT '0',
    `save_password`          int(11)      NOT NULL DEFAULT '0',
    `issue_api_token`        int(1)       NOT NULL DEFAULT '0',
    `edit_role`              int(1)       NOT NULL DEFAULT '0',
    `save_role`              int(1)       NOT NULL DEFAULT '0',
    `delete_role`            int(1)       NOT NULL DEFAULT '0',
    `new_role`               int(1)       NOT NULL DEFAULT '0',
    `access_permissions`     int(1)       NOT NULL DEFAULT '0',
    `bk_manager`             int(1)       NOT NULL DEFAULT '0',
    `new_plugin`             int(1)       NOT NULL DEFAULT '0',
    `edit_plugin`            int(1)       NOT NULL DEFAULT '0',
    `save_plugin`            int(1)       NOT NULL DEFAULT '0',
    `delete_plugin`          int(1)       NOT NULL DEFAULT '0',
    `new_module`             int(1)       NOT NULL DEFAULT '0',
    `edit_module`            int(1)       NOT NULL DEFAULT '0',
    `save_module`            int(1)       NOT NULL DEFAULT '0',
    `delete_module`          int(1)       NOT NULL DEFAULT '0',
    `exec_module`            int(1)       NOT NULL DEFAULT '0',
    `view_eventlog`          int(1)       NOT NULL DEFAULT '0',
    `delete_eventlog`        int(1)       NOT NULL DEFAULT '0',
    `new_web_user`           int(1)       NOT NULL DEFAULT '0',
    `edit_web_user`          int(1)       NOT NULL DEFAULT '0',
    `save_web_user`          int(1)       NOT NULL DEFAULT '0',
    `delete_web_user`        int(1)       NOT NULL DEFAULT '0',
    `web_access_permissions` int(1)       NOT NULL DEFAULT '0',
    `view_unpublished`       int(1)       NOT NULL DEFAULT '0',
    `export_static`          int(1)       NOT NULL DEFAULT '0',
    `remove_locks`           int(1)       NOT NULL DEFAULT '0',
    `view_schedule`          int(1)       NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains information describing the user roles.';

CREATE TABLE IF NOT EXISTS `{PREFIX}user_settings`
(
    `user`          int(11)     NOT NULL,
    `setting_name`  varchar(50) NOT NULL DEFAULT '',
    `setting_value` text,
    PRIMARY KEY (`user`, `setting_name`),
    KEY `setting_name` (`setting_name`),
    KEY `user` (`user`)
) {TABLE_OPTION} COMMENT ='Contains backend user settings.';

CREATE TABLE IF NOT EXISTS `{PREFIX}web_groups`
(
    `id`       int(10) NOT NULL AUTO_INCREMENT,
    `webgroup` int(10) NOT NULL DEFAULT '0',
    `webuser`  int(10) NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`),
    UNIQUE KEY `ix_group_user` (`webgroup`, `webuser`)
) {TABLE_OPTION} COMMENT ='Contains data used for web access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}webgroup_access`
(
    `id`            int(10) NOT NULL AUTO_INCREMENT,
    `webgroup`      int(10) NOT NULL DEFAULT '0',
    `documentgroup` int(10) NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`)
) {TABLE_OPTION} COMMENT ='Contains data used for web access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}webgroup_names`
(
    `id`   int(10)      NOT NULL AUTO_INCREMENT,
    `name` varchar(191) NOT NULL DEFAULT '',
    PRIMARY KEY (`id`),
    UNIQUE KEY `name` (`name`)
) {TABLE_OPTION} COMMENT ='Contains data used for web access permissions.';

CREATE TABLE IF NOT EXISTS `{PREFIX}web_user_attributes`
(
    `id`               int(10)      NOT NULL AUTO_INCREMENT,
    `internalKey`      int(10)      NOT NULL DEFAULT '0',
    `fullname`         varchar(100) NOT NULL DEFAULT '',
    `role`             int(10)      NOT NULL DEFAULT '0',
    `email`            varchar(100) NOT NULL DEFAULT '',
    `phone`            varchar(100) NOT NULL DEFAULT '',
    `mobilephone`      varchar(100) NOT NULL DEFAULT '',
    `blocked`          int(1)       NOT NULL DEFAULT '0',
    `blockeduntil`     int(11)      NOT NULL DEFAULT '0',
    `blockedafter`     int(11)      NOT NULL DEFAULT '0',
    `logincount`       int(11)      NOT NULL DEFAULT '0',
    `lastlogin`        int(11)      NOT NULL DEFAULT '0',
    `thislogin`        int(11)      NOT NULL DEFAULT '0',
    `failedlogincount` int(10)      NOT NULL DEFAULT '0',
    `sessionid`        varchar(100) NOT NULL DEFAULT '',
    `dob`              int(10)      NOT NULL DEFAULT '0',
    `gender`           int(1)       NOT NULL DEFAULT '0' COMMENT '0 - unknown, 1 - Male 2 - female 3 - other',
    `country`          varchar(25)  NOT NULL DEFAULT '',
    `street`           varchar(255) NOT NULL DEFAULT '',
    `city`             varchar(255) NOT NULL DEFAULT '',
    `state`            varchar(25)  NOT NULL DEFAULT '',
    `zip`              varchar(25)  NOT NULL DEFAULT '',
    `fax`              varchar(100) NOT NULL DEFAULT '',
    `photo`            varchar(255) NOT NULL DEFAULT '' COMMENT 'link to photo',
    `comment`          text,
    PRIMARY KEY (`id`),
    KEY `userid` (`internalKey`)
) {TABLE_OPTION} COMMENT ='Contains information for web users.';

CREATE TABLE IF NOT EXISTS `{PREFIX}web_users`
(
    `id`       int(10)      NOT NULL AUTO_INCREMENT,
    `username` varchar(100) NOT NULL DEFAULT '',
    `password` varchar(100) NOT NULL DEFAULT '',
    `cachepwd` varchar(100) NOT NULL DEFAULT '' COMMENT 'Store new unconfirmed password',
    PRIMARY KEY (`id`),
    UNIQUE KEY `username` (`username`)
) {TABLE_OPTION};

CREATE TABLE IF NOT EXISTS `{PREFIX}web_user_settings`
(
    `webuser`       int(11)     NOT NULL,
    `setting_name`  varchar(50) NOT NULL DEFAULT '',
    `setting_value` text,
    PRIMARY KEY (`webuser`, `setting_name`),
    KEY `setting_name` (`setting_name`),
    KEY `webuserid` (`webuser`)
) {TABLE_OPTION} COMMENT ='Contains web user settings.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_drafts`
(
    `docid`         int(10)     NOT NULL,
    `status`        varchar(20) NOT NULL DEFAULT 'draft' COMMENT 'draft,scheduled,failed',
    `content`       mediumtext  NOT NULL,
    `pub_date`      int(20)     NOT NULL DEFAULT '0',
    `failure_code`  varchar(20) NOT NULL DEFAULT '',
    `failure_field` varchar(50) NOT NULL DEFAULT '',
    `editedon`      int(20)     NOT NULL DEFAULT '0',
    `editedby`      int(10)     NOT NULL DEFAULT '0',
    PRIMARY KEY (`docid`),
    KEY `status` (`status`)
) {TABLE_OPTION} COMMENT ='Contains document drafts.';

CREATE TABLE IF NOT EXISTS `{PREFIX}site_revisions`
(
    `id`            int(10)     NOT NULL AUTO_INCREMENT,
    `type`          varchar(20) NOT NULL COMMENT 'document',
    `target_id`     int(10)     NOT NULL,
    `content`       mediumtext  NOT NULL,
    `source`        varchar(20) NOT NULL,
    `restored_from` int(10)     NOT NULL DEFAULT '0',
    `createdon`     int(20)     NOT NULL DEFAULT '0',
    `createdby`     int(10)     NOT NULL DEFAULT '0' COMMENT '0: unknown',
    PRIMARY KEY (`id`),
    KEY `idx_target` (`type`, `target_id`, `id`)
) {TABLE_OPTION} COMMENT ='Contains revisions of site contents.';

DROP TABLE IF EXISTS `{PREFIX}page_cache`;

CREATE TABLE IF NOT EXISTS `{PREFIX}page_cache`
(
    `cache_key`   char(64)   NOT NULL,
    `url`         text       NOT NULL,
    `document_id` int(10)    NOT NULL DEFAULT '0',
    `created_at`  int(20)    NOT NULL DEFAULT '0',
    `build_ms`    int(10)    NOT NULL DEFAULT '0',
    `document`    mediumblob,
    `content`     mediumblob,
    PRIMARY KEY (`cache_key`),
    KEY `document_id` (`document_id`)
) {TABLE_OPTION} COMMENT ='Contains cached pages of the site.';
