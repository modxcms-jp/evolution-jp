/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.20-11.8.9-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: localhost    Database: evodb
-- ------------------------------------------------------
-- Server version	11.8.9-MariaDB-ubu2404

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;

--
-- Table structure for table `modx_active_users`
--

DROP TABLE IF EXISTS `modx_active_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_active_users` (
  `internalKey` int(9) NOT NULL DEFAULT 0,
  `username` varchar(50) NOT NULL DEFAULT '',
  `lasthit` int(20) NOT NULL DEFAULT 0,
  `id` int(10) NOT NULL DEFAULT 0,
  `action` varchar(10) NOT NULL DEFAULT '',
  `ip` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`internalKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data about active users.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_active_users`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_active_users` WRITE;
/*!40000 ALTER TABLE `modx_active_users` DISABLE KEYS */;
INSERT INTO `modx_active_users` VALUES
(1,'admin',1796530195,0,'28','172.28.0.1');
/*!40000 ALTER TABLE `modx_active_users` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_categories`
--

DROP TABLE IF EXISTS `modx_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category` varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Categories to be used snippets,tv,chunks, etc';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_categories`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_categories` WRITE;
/*!40000 ALTER TABLE `modx_categories` DISABLE KEYS */;
INSERT INTO `modx_categories` VALUES
(1,'Demo Content'),
(2,'Manager and Admin'),
(3,'Content'),
(4,'Forms'),
(5,'Navigation'),
(6,'Login');
/*!40000 ALTER TABLE `modx_categories` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_document_groups`
--

DROP TABLE IF EXISTS `modx_document_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_document_groups` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `document_group` int(10) NOT NULL DEFAULT 0,
  `document` int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `document` (`document`),
  KEY `document_group` (`document_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_document_groups`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_document_groups` WRITE;
/*!40000 ALTER TABLE `modx_document_groups` DISABLE KEYS */;
/*!40000 ALTER TABLE `modx_document_groups` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_documentgroup_names`
--

DROP TABLE IF EXISTS `modx_documentgroup_names`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_documentgroup_names` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL DEFAULT '',
  `private_memgroup` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'determine whether the document group is private to manager users',
  `private_webgroup` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'determines whether the document is private to web users',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_documentgroup_names`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_documentgroup_names` WRITE;
/*!40000 ALTER TABLE `modx_documentgroup_names` DISABLE KEYS */;
INSERT INTO `modx_documentgroup_names` VALUES
(1,'p1070dg',0,0);
/*!40000 ALTER TABLE `modx_documentgroup_names` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_manager_log`
--

DROP TABLE IF EXISTS `modx_manager_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_manager_log` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `timestamp` int(20) NOT NULL DEFAULT 0,
  `internalKey` int(10) NOT NULL DEFAULT 0,
  `username` varchar(255) DEFAULT NULL,
  `action` int(10) NOT NULL DEFAULT 0,
  `itemid` varchar(10) DEFAULT '0',
  `itemname` varchar(255) DEFAULT NULL,
  `message` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains a record of user interaction.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_manager_log`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_manager_log` WRITE;
/*!40000 ALTER TABLE `modx_manager_log` DISABLE KEYS */;
INSERT INTO `modx_manager_log` VALUES
(1,1796530188,1,'admin',58,'-','MODX','Logged in'),
(2,1796530189,1,'admin',17,'x','-','Editing settings'),
(3,1796530189,1,'admin',17,'x','-','Editing settings'),
(4,1796530190,1,'admin',30,'x','-','Saving settings'),
(5,1796530190,1,'admin',26,'x','-','Refreshing site'),
(6,1796530194,1,'admin',58,'-','MODX','Logged in'),
(7,1796530195,1,'admin',27,'1','Home','Editing resource'),
(8,1796530195,1,'admin',58,'-','MODX','Logged in'),
(9,1796530195,1,'admin',28,'x','-','Changing password');
/*!40000 ALTER TABLE `modx_manager_log` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_manager_users`
--

DROP TABLE IF EXISTS `modx_manager_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_manager_users` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL DEFAULT '',
  `password` varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains login information for backend users.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_manager_users`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_manager_users` WRITE;
/*!40000 ALTER TABLE `modx_manager_users` DISABLE KEYS */;
INSERT INTO `modx_manager_users` VALUES
(1,'admin','$2y$12$qsoiVbgro3QN3vWuiYgVq.StrI5lFy5URPBvAaKwNKwyD8w5pAvQW'),
(2,'editor','$2y$12$IuBw3PxBkDOHC598jL5eqeVzIzg9n1owFT.a2WihBv5.B1pEbImcq');
/*!40000 ALTER TABLE `modx_manager_users` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_member_groups`
--

DROP TABLE IF EXISTS `modx_member_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_member_groups` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `user_group` int(10) NOT NULL DEFAULT 0,
  `member` int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ix_group_member` (`user_group`,`member`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_member_groups`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_member_groups` WRITE;
/*!40000 ALTER TABLE `modx_member_groups` DISABLE KEYS */;
/*!40000 ALTER TABLE `modx_member_groups` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_membergroup_access`
--

DROP TABLE IF EXISTS `modx_membergroup_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_membergroup_access` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `membergroup` int(10) NOT NULL DEFAULT 0,
  `documentgroup` int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_membergroup_access`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_membergroup_access` WRITE;
/*!40000 ALTER TABLE `modx_membergroup_access` DISABLE KEYS */;
INSERT INTO `modx_membergroup_access` VALUES
(1,1,1);
/*!40000 ALTER TABLE `modx_membergroup_access` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_membergroup_names`
--

DROP TABLE IF EXISTS `modx_membergroup_names`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_membergroup_names` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_membergroup_names`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_membergroup_names` WRITE;
/*!40000 ALTER TABLE `modx_membergroup_names` DISABLE KEYS */;
INSERT INTO `modx_membergroup_names` VALUES
(1,'p1070ug');
/*!40000 ALTER TABLE `modx_membergroup_names` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_migrations`
--

DROP TABLE IF EXISTS `modx_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_migrations` (
  `id` varchar(100) NOT NULL,
  `applied_at` int(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_migrations`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_migrations` WRITE;
/*!40000 ALTER TABLE `modx_migrations` DISABLE KEYS */;
INSERT INTO `modx_migrations` VALUES
('00000000_baseline',1796530186),
('20261031_093958_fix_shifted_role3_permissions',1796530186),
('20261107_112600_retire_manager_messages',1796530186),
('20261107_120000_carry_over_tinymce_body_attributes',1796530186),
('20261107_130000_rename_tinymce_editor_setting',1796530186),
('20261107_180000_unblock_legacy_temporary_login_locks',1796530186),
('20261111_120000_delete_orphan_document_group_rows',1796530186),
('20261114_113541_retire_manager_inline_style',1796530186),
('20261114_230000_remove_theme_welcome_copies',1796530186),
('20261117_200000_remove_old_cli_entry',1796530186),
('20261118_120000_align_migrations_table_collation',1796530186),
('20261118_130000_drop_empty_retired_tables',1796530186),
('20261118_180538_retire_html_import',1796530186),
('20261121_180000_add_file_upload_permission',1796530186),
('20261126_120000_remove_old_file_browser',1796530186),
('20261129_212445_move_server_offset_to_site_timezone',1796530186),
('20261201_120000_remove_docmanager_tv_ajax',1796530186),
('20261201_180000_recalc_document_private_flags',1796530186),
('20261201_180000_remove_orphan_resource_drafts',1796530186),
('20261202_180000_remove_xhtml_urls_setting',1796530186),
('20261203_120000_remove_cli_db_backup',1796530186),
('20261203_180000_remove_unused_manager_style_images',1796530186),
('20261206_120000_log_drafts_with_non_content_changes',1796530186);
/*!40000 ALTER TABLE `modx_migrations` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_content`
--

DROP TABLE IF EXISTS `modx_site_content`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_content` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL DEFAULT 'document',
  `contentType` varchar(50) NOT NULL DEFAULT 'text/html',
  `pagetitle` varchar(255) NOT NULL DEFAULT '',
  `longtitle` varchar(255) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  `alias` varchar(245) DEFAULT '',
  `link_attributes` varchar(255) NOT NULL DEFAULT '' COMMENT 'Link attriubtes',
  `published` int(1) NOT NULL DEFAULT 0,
  `pub_date` int(20) NOT NULL DEFAULT 0,
  `unpub_date` int(20) NOT NULL DEFAULT 0,
  `parent` int(10) NOT NULL DEFAULT 0,
  `isfolder` int(1) NOT NULL DEFAULT 0,
  `introtext` text DEFAULT NULL COMMENT 'Used to provide quick summary of the document',
  `content` mediumtext DEFAULT NULL,
  `richtext` tinyint(1) NOT NULL DEFAULT 1,
  `template` int(10) NOT NULL DEFAULT 0,
  `menuindex` int(10) NOT NULL DEFAULT 0,
  `searchable` int(1) NOT NULL DEFAULT 1,
  `cacheable` int(1) NOT NULL DEFAULT 1,
  `createdby` int(10) NOT NULL DEFAULT 0,
  `createdon` int(20) NOT NULL DEFAULT 0,
  `editedby` int(10) NOT NULL DEFAULT 0,
  `editedon` int(20) NOT NULL DEFAULT 0,
  `deleted` int(1) NOT NULL DEFAULT 0,
  `deletedon` int(20) NOT NULL DEFAULT 0,
  `deletedby` int(10) NOT NULL DEFAULT 0,
  `publishedon` int(20) NOT NULL DEFAULT 0 COMMENT 'Date the document was published',
  `publishedby` int(10) NOT NULL DEFAULT 0 COMMENT 'ID of user who published the document',
  `menutitle` varchar(255) NOT NULL DEFAULT '' COMMENT 'Menu title',
  `donthit` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Disable page hit count',
  `privateweb` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Private web document',
  `privatemgr` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Private manager document',
  `content_dispo` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0-inline, 1-attachment',
  `hidemenu` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Hide document from menu',
  `alias_visible` int(2) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `parent` (`parent`),
  KEY `aliasidx` (`alias`),
  KEY `typeidx` (`type`)
) ENGINE=InnoDB AUTO_INCREMENT=34 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains the site document tree.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_content`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_content` WRITE;
/*!40000 ALTER TABLE `modx_site_content` DISABLE KEYS */;
INSERT INTO `modx_site_content` VALUES
(1,'document','text/html','Home','Welcome to MODX','このサンプルサイトが個性的なウェブサイトを構築するためのヒントになれば幸いです。','index','',1,0,0,0,0,'Create and do amazing things with MODX','<div class=\"row\">\n[[Ditto?\n&display=3\n&parents=8\n&orderBy=\'menuindex ASC\'\n&tpl=\'@CODE:\n    <div class=\"col-md-4\">\n      <h2 class=\"h3\">[+pagetitle+]</h2>\n      <p>[+content:strip_tags:summary+]  </p>\n      <p><a role=\"button\" href=\"[+url+]\" class=\"btn btn-default\">View details »</a></p>\n    </div>\n\'\n]]\n</div>\n',0,2,1,1,1,1,1144904400,1,1338330033,0,0,0,1144904400,0,'Home',0,0,0,0,1,1),
(2,'document','text/html','新着情報','新着情報の一覧','','news','',1,0,0,0,1,'','<dl class=\"dl-horizontal\">\n[[Ditto?\n&parents=2\n&orderBy=publishedon\n&tpl=\'@CODE:\n<dt>[+createdon:date=`%Y年%-m月%-d日`+]</dt>\n<dd><a href=\"[+url+]\">[+pagetitle+]</a></dd>\n\'\n]]\n</dl>\n',0,2,2,0,1,1,1144904400,1,1159818696,0,0,0,1144904400,0,'新着情報',0,0,0,0,0,1),
(3,'document','text/html','お問い合わせ','お問い合わせ [(site_name)]','','contact','',1,0,0,0,1,'','[[eForm\n   &tpl      = `14`              // 【必須】フォーム本体のHTMLコード(リソースIDで指定)\n   &report   = `15`              // 【必須】送信するメールのひな型(リソースIDで指定)\n   &subject  = `[+subject+]`     // 送信するメールのタイトル。任意の文字列または変数を指定できます\n   &to       = `[(emailsender)]` // メールの送り先。メールアドレス文字列または変数を指定できます\n   &ccsender = `1`               // 送信主にもCCを送る場合は値を1に\n   &gotoid   = `13`              // 送信完了後に表示するページのリソースID\n]]\n',0,2,5,1,1,1,1144904400,1,1159303922,0,0,0,1144904400,0,'お問い合わせ',0,0,0,0,0,1),
(4,'document','text/html','404 - Document Not Found','お探しのページが見当たりません (Page Not Found)','','doc-not-found','',1,0,0,0,0,'','<p>\n存在しないページへアクセスしたようです。 ログインするか、 以下のページにアクセスしてください:\n</p>\n<div>[[Wayfinder? &startId=`0` &showDescription=`1`]]</div>\n\n',1,2,10,0,1,1,1144904400,1,1159301173,0,0,0,1144904400,0,'',0,0,0,0,1,1),
(5,'document','text/html','新サービスのお知らせ','新サービスのお知らせ','','newservice','',1,0,0,2,0,'','<p>新サービスのお知らせです。</p>\n',1,2,0,1,1,1,1718845200,1,1718845200,0,0,0,1718845200,0,'',0,0,0,0,1,1),
(7,'document','text/html','サイトをオープンしました。','サイトをオープンしました','','begin','',1,0,0,2,0,'','<p>サイトをオープンしました。MODXで作りました。</p>\n',1,2,2,1,1,1,1718931600,1,1718931600,0,0,0,1718931600,0,'',0,0,0,0,1,1),
(8,'document','text/html','MODXの主な特長','MODXの主な特長','デザインワークの自由度が高く、動作が軽い。MODXは、スキルに自信があるデザイナーの強い味方です。','features','',1,0,0,0,1,'','<p>コアが直接出力するhtmlコードがほとんどないMODXは、Ajaxテクニックを自由自在に扱うことができます。アクセシビリティの高い、正しいCSSレイアウトのサイト管理も簡単にできます。ウェブ標準に則ったサイト作成が簡単にできます。（もし必要なら、tableタグに依存したレイアウトも簡単です）</p>',0,2,3,1,1,1,1144904400,1,1338330246,0,0,0,1144904400,1,'MODXの特長',0,0,0,0,0,1),
(9,'document','text/html','拡張性豊かなデザインワーク','拡張性豊かなデザインワーク','','extendable','',1,1159264800,0,8,0,'','<p><strong>自由自在なデザインワーク</strong></p>\n<p>コアが直接出力するhtmlコードがほとんどないMODXは、Ajaxテクニックを自由自在に扱うことができます。アクセシビリティの高い、正しいCSSレイアウトのサイト管理も簡単にできます。ウェブ標準に則ったサイト作成が簡単にできます。(もし必要なら、tableタグに依存したレイアウトも簡単です)</p>',1,2,1,1,1,1,1144904400,1,1338331550,0,0,0,1159264800,0,'デザインワーク',0,0,0,0,0,1),
(10,'document','text/html','メニューとリスト','自由度が高いメニューとリスト','','menus','',1,1159178400,0,8,0,'','<p>ナビゲーション表示はWayfinder（ウェイファインダー）、複数コンテンツのリスト表示はDitto（ディトーまたはディット）を使います。</p>\n<h3>Wayfinder - メニュー生成スニペット</h3>\n<p>このサイトでは、Wayfinderはグローバルナビゲーションの生成に用いていますが、ドロップダウンなどあらゆるタイプのメニューを生成できます。サイトマップやパン屑リストの出力に用いることもできます。</p>\n<h3>Ditto（ディトー - 文章のリストアップスニペット）</h3>\n<p>新着情報の一覧を生成したり、サイトマップを作ったり、テンプレート変数との組み合わせで関連文書をリストアップしたり、RSSフィードの生成を行ったりします。Wayfinderとは異なるアプローチでナビゲーションを作ることもできます。このサイトでは、新着情報の記事一覧の表示に使われています。</p>',1,2,2,1,1,1,1144904400,1,1338331594,0,0,0,1159178400,0,'メニューとリスト',0,0,0,0,0,1),
(11,'document','text/html','コンテンツ管理','コンテンツ管理','','cms','',1,0,0,8,0,'','<h3>管理画面からコンテンツ管理</h3>\n<p>管理画面では、コンテンツを新規追加したり、テンプレートを調整したり、ウェブサイトを構成する各種パーツの管理が簡単にできます。ユーザグループごとに、管理画面の操作権限を設定することもできます。また、モジュールを追加して、他のデータセットと連動したり、管理業務を簡易化することも可能です。</p>\n<h3>ウェブページ側からコンテンツ管理</h3>\n<p>QuickManager（クイックマネージャー）を使えば、サイトをブラウザーで見ながら、ページの内容を編集できます。管理画面を経由せず、ほとんどのコンテンツ要素とテンプレート変数を手軽に編集できます。</p>\n<h3>テンプレート変数はデータバインディングが可能</h3>\n<p>「テンプレート変数」は、高機能なカスタムフィールドです。単なるテキストの入力項目ではなく、PHP処理と連動した柔軟なコントロールが可能です。</p>',1,2,3,1,1,1,1144904400,1,1338331537,0,0,0,1144904400,0,'コンテンツ管理',0,0,0,0,0,1),
(12,'document','text/html','サポート','サポート','','geting-help','',1,0,0,0,0,'','<p>\n<a href=\"https://modx.jp/\" target=\"_blank\">MODX開発チーム</a>はドキュメントの改良に努めています。\n</p>\n<ul>\n	<li>MODXのテンプレート構築に関する基本的なノウハウについては、<a href=\"https://modx.jp/docs.html\" target=\"_blank\">デザイナーズガイドをご覧ください</a>。</li>\n	<li>MODXを利用したコンテンツの編集方法については、<a href=\"https://modx.jp/docs.html\" target=\"_blank\">コンテンツエディターガイドをご覧ください</a>。</li>\n	<li>管理ツールの詳細とユーザーやグループの設定については、<a href=\"https://modx.jp/docs.html\" target=\"_blank\">アドミニストレーションガイドを精読してください</a>。</li>\n	<a href=\"https://modx.jp/docs.html\" target=\"_blank\">デベロッパーズガイドで</a>MODXの構造とAPIについて記述しています。\n	<li>もし誰かがこのサイトをインストールしていて、それを見たあなた自身がMODXについて知りたくなったとしたら、<a href=\"https://modx.jp/docs.html\" target=\"_blank\">スタートガイドをご覧ください</a>。</li>\n</ul>\n<p>\n</p>',1,2,4,1,1,1,1144904400,1,1144904400,0,0,0,1144904400,0,'サポート',0,0,0,0,0,1),
(13,'document','text/html','ありがとうございます','','','thanks','',1,0,0,3,0,'','<h3>ありがとうございます!</h3>\n<p>\nお問い合わせを受け付けました。また、あなたのメールアドレスに送信内容のコピーが届いているはずです。\n</p>\n<p>\n内容をチェックし、お返事いたします。\n</p>',1,2,12,1,1,1,1159302141,1,1159302892,0,0,0,1159302141,1,'',0,0,0,0,1,1),
(14,'document','text/html','フォーム本体','','','formbody','',0,0,0,3,0,'','<style type=\"text/css\">\n	label                                      {width:150px;}\n	.form-inline input[type=text].form-control {width:300px;}\n	.form-inline select.form-control           {width:300px;}\n	.form-inline textarea.form-control         {width:500px;height:150px;}\n	div.errors                                 {color:#f00;}\n</style>\n<p class=\"error\">[+validationmessage+]</p>\n<form method=\"post\" action=\"[~[*id*]~]\">\n<!-- formパーツのname値でemail/subjectの2つだけが特別な値。eform属性は入力必須項目などを設定します -->\n	<fieldset>\n		<h3>お問い合わせフォーム(eFormの機能)</h3>\n		<div class=\"form-group form-inline\">\n		<label for=\"お名前\">お名前</label>\n		<input name=\"お名前\" class=\"text form-control\" type=\"text\" />\n		</div>\n		<div class=\"form-group form-inline\">\n		<label for=\"email\">メールアドレス</label>\n		<input name=\"email\" class=\"text form-control\" type=\"text\" eform=\"メールアドレス:email:1\" />\n		</div>\n		<div class=\"form-group form-inline\">\n		<label>種別</label>\n		<select name=\"subject\" class=\"form-control\">\n			<option value=\"一般的な質問\">一般的な質問</option>\n			<option value=\"取材申し込み\">取材申し込み</option>\n			<option value=\"業務提携のご相談\">業務提携のご相談</option>\n		</select>\n		</div>\n		<div class=\"form-group form-inline\">\n		<label>メッセージ</label>\n		<textarea name=\"問い合わせ内容\" class=\"form-control\" rows=\"4\" cols=\"20\"></textarea>\n		</div>\n		<input type=\"submit\" name=\"contact\" class=\"btn btn-primary\" value=\"送信する\" />\n	</fieldset>\n</form>\n',0,0,1,0,1,1,1329185447,1,1338329248,0,0,0,0,0,'',0,0,0,0,1,1),
(15,'document','text/html','送信メールのひな型','','','tpl','',0,0,0,3,0,'','ウェブサイトの問い合わせフォームからの送信です。\n\n--------------------------------------------------------\nお名前 : [+お名前+] さん\nEmail :  [+email+]\n件 名  :  [+subject+]\n内 容  :\n[+問い合わせ内容+]\n--------------------------------------------------------\n',0,0,2,0,1,1,1329185532,1,1329185540,0,0,0,0,0,'',0,0,0,0,0,1),
(20,'document','text/html','p1070 trash A','','','p1070-trash-a','',0,0,0,0,0,NULL,'a',1,2,20,1,1,1,1700000000,1,1700000000,1,1700000100,1,0,0,'',0,0,0,0,0,1),
(21,'document','text/html','p1070 trash B','','','p1070-trash-b','',0,0,0,0,0,NULL,'b',1,2,21,1,1,1,1700000000,1,1700000000,1,1700000200,1,0,0,'',0,0,0,0,0,1),
(22,'document','text/html','p1070 trash C','','','p1070-trash-c','',0,0,0,0,0,NULL,'c',1,2,22,1,1,1,1700000000,1,1700000000,1,1700000300,1,0,0,'',0,0,0,0,0,1),
(23,'document','text/html','p1070 unpublished','','','p1070-unpub','',0,0,0,0,0,NULL,'unpub',1,2,23,1,1,1,1700000000,1,1700000000,0,0,0,0,0,'',0,0,0,0,0,1),
(24,'document','text/html','p1070 request tag','','','p1070-req','',1,0,0,0,0,NULL,'REQ=[[$_REQUEST[p1070]]]=END',1,0,24,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(25,'reference','text/html','p1070 weblink','','','p1070-link','',1,0,0,0,0,NULL,'https://example.com/path',1,0,25,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(26,'document','text/html','p1070 expired','','','p1070-expired','',1,0,1700000100,0,0,NULL,'EXPIRED-BODY',1,0,26,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(27,'document','text/html','p1070 target','','','p1070-target','',1,0,0,0,0,NULL,'target',1,2,27,1,1,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(28,'document','text/html','p1070 plain','','','p1070-plain','',1,0,0,0,0,NULL,'plain',1,2,28,1,1,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(29,'document','text/html','p1070 redirect','','','p1070-redir','',1,0,0,0,0,NULL,'[[p1070redir]]',1,0,29,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(30,'document','text/html','p1070 ditto request','','','p1070-ditto-req','',1,0,0,0,0,NULL,'[[Ditto? &parents=`2` &extenders=`request` &display=`2` &orderBy=`menuindex ASC` &tpl=`@CODE:<li>[+pagetitle+]</li>`]]',1,0,30,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(31,'document','text/html','p1070 ditto date','','','p1070-ditto-date','',1,0,0,0,0,NULL,'[[Ditto? &parents=`2` &extenders=`dateFilter` &dateSource=`createdon` &dateFilterSource=`dq` &display=`all` &orderBy=`menuindex ASC` &tpl=`@CODE:<li>[+pagetitle+]</li>`]]',1,0,31,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(32,'document','text/html','p1070 ditto json','','','p1070-ditto-json','',1,0,0,0,0,NULL,'[[Ditto? &parents=`2` &format=`json` &display=`1` &orderBy=`menuindex ASC`]]',1,0,32,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1),
(33,'document','text/html','p1070 weblogin','','','p1070-weblogin','',1,0,0,0,0,NULL,'[[WebLogin?]]',1,0,33,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,'',0,0,0,0,0,1);
/*!40000 ALTER TABLE `modx_site_content` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_htmlsnippets`
--

DROP TABLE IF EXISTS `modx_site_htmlsnippets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_htmlsnippets` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT 'Chunk',
  `published` int(1) NOT NULL DEFAULT 1,
  `pub_date` int(20) NOT NULL DEFAULT 0,
  `unpub_date` int(20) NOT NULL DEFAULT 0,
  `editor_type` int(11) NOT NULL DEFAULT 0 COMMENT '0-plain text,1-rich text,2-code editor',
  `category` int(11) NOT NULL DEFAULT 0 COMMENT 'category id',
  `cache_type` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Cache option',
  `snippet` mediumtext DEFAULT NULL,
  `locked` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains the site chunks.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_htmlsnippets`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_htmlsnippets` WRITE;
/*!40000 ALTER TABLE `modx_site_htmlsnippets` DISABLE KEYS */;
INSERT INTO `modx_site_htmlsnippets` VALUES
(1,'mm_rules','ManagerManager用のカスタマイズルール(サンプル)',1,0,0,0,2,0,'mm_widget_showimagetvs(); // Imageタイプのテンプレート変数の画像をプレビューします\nif (config(\'track_visitors\') === \'0\') mm_hideFields(\'log\');\n\n/* ==========================================================\nhttp://modx.jp/docs/extras/plugins/mm.html\nドキュメント\n\n// 以下、サンプルとして参考にしてみてください。\n\n//     mm_widget_tags(\'documentTags\'); // Give blog tag editing capabilities to the \'documentTags\' TV\n\n// mm_renameField(\'introtext\',\'ページの要約\'); //「introtext」の項目名を変更する\n// mm_changeFieldHelp(\'alias\', \'このページのエイリアス名を入力。URLとして用いるため半角英数で。\'); // エイリアスのチップヘルプをカスタマイズ\n// mm_widget_colors(\'color\', \'#666666\'); // マウス操作で色を選択しカラーコードを入力するウィジェット\n\n// Administratorロール以外(!1でID=1以外という意味)のメンバーに対する指定\n// mm_hideFields(\'link_attributes\', \'!1\');\n// mm_hideFields(\'loginName \', \'!1\');\n// mm_renameField(\'alias\',\'URL alias\',\'!1\');\n\n\n// 「$news_role」と「$news_tpl」それぞれにロールID・テンプレートIDを設定します。\n\n// $news_role = \'3\';\n// mm_hideFields(\'pagetitle,menutitle,link_attributes,template,menuindex,description,show_in_menu,which_editor,is_folder,is_richtext,log,searchable,cacheable,clear_cache\', $news_role); // 大半の入力項目を隠して投稿画面をシンプルにします\n// mm_renameTab(\'settings\', \'公開設定\', $news_role); // settingsタブのタブ名を変更します\n// mm_synch_fields(\'pagetitle,menutitle,longtitle\', $news_role); // 3つの入力項目の値を揃えます\n// mm_renameField(\'longtitle\',\'Headline\', $news_role, \'\', \'This will be displayed at the top of each page\');\n\n// 新着情報テンプレート用(サンプルコンテンツには含まれない架空のテンプレートです)\n// $news_tpl = \'8\';\n// mm_createTab(\'Categories\',\'HrCats\', \'\', $news_tpl, \'\', \'600\'); // 投稿画面にHrCatsというタブを追加\n// mm_moveFieldsToTab(\'updateImage1\', \'general\', \'\', $news_tpl); // テンプレート変数「updateImage1」をgeneralタブに移動\n// mm_hideFields(\'menuindex,show_in_menu\', \'\', $news_tpl); // menuindexとshow_in_menuを隠す\n// mm_changeFieldHelp(\'longtitle\', \'ヘッドラインとして表示されます\', \'\', $news_tpl); // チップヘルプをカスタマイズ\n// mm_changeFieldHelp(\'introtext\', \'A short summary of the story\', \'\', $news_tpl);\n// mm_changeFieldHelp(\'parent\', \'To move this story to a different folder: Click this icon to activate, then choose a new folder in the tree on the left.\', \'\', $news_tpl);\n*/\n',0);
/*!40000 ALTER TABLE `modx_site_htmlsnippets` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_module_access`
--

DROP TABLE IF EXISTS `modx_site_module_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_module_access` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `module` int(11) NOT NULL DEFAULT 0,
  `usergroup` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Module users group access permission';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_module_access`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_module_access` WRITE;
/*!40000 ALTER TABLE `modx_site_module_access` DISABLE KEYS */;
/*!40000 ALTER TABLE `modx_site_module_access` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_module_depobj`
--

DROP TABLE IF EXISTS `modx_site_module_depobj`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_module_depobj` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module` int(11) NOT NULL DEFAULT 0,
  `resource` int(11) NOT NULL DEFAULT 0,
  `type` int(2) NOT NULL DEFAULT 0 COMMENT '10-chunks, 20-docs, 30-plugins, 40-snips, 50-tpls, 60-tvs',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Module Dependencies';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_module_depobj`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_module_depobj` WRITE;
/*!40000 ALTER TABLE `modx_site_module_depobj` DISABLE KEYS */;
INSERT INTO `modx_site_module_depobj` VALUES
(1,1,1,40),
(2,1,1,30);
/*!40000 ALTER TABLE `modx_site_module_depobj` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_modules`
--

DROP TABLE IF EXISTS `modx_site_modules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_modules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '0',
  `editor_type` int(11) NOT NULL DEFAULT 0 COMMENT '0-plain text,1-rich text,2-code editor',
  `disabled` tinyint(4) NOT NULL DEFAULT 0,
  `category` int(11) NOT NULL DEFAULT 0 COMMENT 'category id',
  `wrap` tinyint(4) NOT NULL DEFAULT 0,
  `locked` tinyint(4) NOT NULL DEFAULT 0,
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT 'url to module icon',
  `enable_resource` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'enables the resource file feature',
  `resourcefile` varchar(255) NOT NULL DEFAULT '' COMMENT 'a physical link to a resource file',
  `createdon` int(11) NOT NULL DEFAULT 0,
  `editedon` int(11) NOT NULL DEFAULT 0,
  `guid` varchar(32) NOT NULL DEFAULT '' COMMENT 'globally unique identifier',
  `enable_sharedparams` tinyint(4) NOT NULL DEFAULT 0,
  `properties` text DEFAULT NULL,
  `modulecode` mediumtext DEFAULT NULL COMMENT 'module boot up code',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Site Modules';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_modules`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_modules` WRITE;
/*!40000 ALTER TABLE `modx_site_modules` DISABLE KEYS */;
INSERT INTO `modx_site_modules` VALUES
(1,'Doc Manager','<strong>1.2</strong> テンプレート・権限・公開／非公開などのドキュメント設定を一括変更',0,0,2,0,0,'',0,'',0,0,'',1,'','include MODX_BASE_PATH.\'assets/modules/docmanager/bootstrap.php\';\n');
/*!40000 ALTER TABLE `modx_site_modules` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_plugin_events`
--

DROP TABLE IF EXISTS `modx_site_plugin_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_plugin_events` (
  `pluginid` int(10) NOT NULL,
  `evtid` int(10) NOT NULL DEFAULT 0,
  `priority` int(10) NOT NULL DEFAULT 0 COMMENT 'determines plugin run order',
  PRIMARY KEY (`pluginid`,`evtid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Links to system events';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_plugin_events`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_plugin_events` WRITE;
/*!40000 ALTER TABLE `modx_site_plugin_events` DISABLE KEYS */;
INSERT INTO `modx_site_plugin_events` VALUES
(1,11,0),
(1,81,0),
(1,93,0),
(1,99,0),
(1,206,0),
(2,28,0),
(2,29,0),
(2,30,0),
(2,35,0),
(2,206,0),
(3,3,0),
(3,13,0),
(3,28,0),
(3,31,0),
(3,92,0),
(4,85,0),
(4,87,0),
(4,88,0),
(5,209,0),
(5,210,0),
(5,211,0);
/*!40000 ALTER TABLE `modx_site_plugin_events` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_plugins`
--

DROP TABLE IF EXISTS `modx_site_plugins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_plugins` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT 'Plugin',
  `editor_type` int(11) NOT NULL DEFAULT 0 COMMENT '0-plain text,1-rich text,2-code editor',
  `category` int(11) NOT NULL DEFAULT 0 COMMENT 'category id',
  `cache_type` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Cache option',
  `plugincode` mediumtext DEFAULT NULL,
  `locked` tinyint(4) NOT NULL DEFAULT 0,
  `properties` text DEFAULT NULL COMMENT 'Default Properties',
  `error_reporting` varchar(8) NOT NULL DEFAULT 'inherit' COMMENT 'PHP error level override',
  `disabled` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'Disables the plugin',
  `moduleguid` varchar(32) NOT NULL DEFAULT '' COMMENT 'GUID of module from which to import shared parameters',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains the site plugins.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_plugins`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_plugins` WRITE;
/*!40000 ALTER TABLE `modx_site_plugins` DISABLE KEYS */;
INSERT INTO `modx_site_plugins` VALUES
(1,'Forgot Manager Login','<strong>1.3</strong> 管理画面のログインパスワードを忘れた時に、一時的に無条件ログインできるURLを発行',0,2,0,'include_once(MODX_BASE_PATH . \'assets/plugins/fmp/fmp.class.inc.php\');\n$forgot = new ForgotManagerPassword();\n$forgot->run();\n',0,'','inherit',0,''),
(2,'ManagerManager','<strong>0.4.1</strong> 投稿画面を自由自在にカスタマイズ。',0,2,0,'// You can put your ManagerManager rules EITHER in a chunk OR in an external file - whichever suits your development style the best\n\n// To use an external file, put your rules in /assets/plugins/managermanager/mm_rules.inc.php\n// (you can rename default.mm_rules.inc.php and use it as an example)\n// The chunk SHOULD have php opening tags at the beginning and end\n\n// If you want to put your rules in a chunk (so you can edit them through the Manager),\n// create the chunk, and enter its name in the configuration tab.\n// The chunk should NOT have php tags at the beginning or end\n\n// ルールが出力する JS は Evo.ready() の中で動く。共通の部品は assets/plugins/managermanager/mm.js（window.MM）\n\n// You don\'t need to change anything else from here onwards\n//-------------------------------------------------------\n\n// Run the main code\n$mm_path = config(\'base_path\') . \'assets/plugins/managermanager/mm.inc.php\';\ninclude_once($mm_path);\n$mm = new MANAGERMANAGER();\n$mm->run();\n',0,'&config_chunk=Configuration Chunk;text;mm_rules;','inherit',0,''),
(3,'Quick Manager+','<strong>1.5.7</strong> 管理画面へのアクセス不要。今開いているページから編集ウィンドウを開きます',0,2,0,'$version = \'1.5.7\';\n\n// In manager\nif (!isset($_SESSION[\'mgrValidated\'])) {\n	return;\n}\n\ninclude_once(config(\'base_path\').\'assets/plugins/qm/qm.inc.php\');\n$modx->event->params[\'version\'] = $version;\n$qm = new Qm($modx, $modx->event->params);\n$qm->run();\n',0,'&loadtb=Load modal box in front-end;list;true,false;true &tbwidth=Modal box window width;text;90% &tbheight=Modal box window height;text;100% &hidefields=Hide document fields from front-end editors;text;parent &hidetabs=Hide document tabs from front-end editors;text; &hidesections=Hide document sections from front-end editors;text; &addbutton=Show add document here button;list;true,false;true &tpltype=New document template type;list;config,parent,id,selected,sibling,system;config &tplid=New document template id;int; &custombutton=Custom buttons;textarea; &managerbutton=Show go to manager button;list;true,false;true &logout=Logout to;list;manager,front-end;front-end &disabled=Plugin disabled on documents;text; &autohide=Autohide toolbar;list;true,false;true &editbuttons=Inline edit buttons;list;true,false;false &editbclass=Edit button CSS class;text;qm-edit &newbuttons=Inline new resource buttons;list;true,false;false &newbclass=New resource button CSS class;text;qm-new &tvbuttons=Inline template variable buttons;list;true,false;false &tvbclass=Template variable button CSS class;text;qm-tv','inherit',0,''),
(4,'TinyMCE 7 Rich Text Editor','<strong>1.0.1</strong> Modern TinyMCE 7 integration for Evolution CMS.',0,2,0,'require MODX_BASE_PATH . \'assets/plugins/tinymce7/plugin.tinymce7.php\';\n',0,'','inherit',0,''),
(5,'p1070probe','probe',0,0,0,'$e = evo()->event; $e->output(\'<!--P1070 \' . $e->name . \' \' . json_encode($e->params) . \'-->\');',0,'','inherit',0,'');
/*!40000 ALTER TABLE `modx_site_plugins` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_revision`
--

DROP TABLE IF EXISTS `modx_site_revision`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_revision` (
  `internalKey` int(10) NOT NULL AUTO_INCREMENT,
  `element` varchar(32) NOT NULL DEFAULT 'resource' COMMENT 'resource, template, chunk, snippet, plugin, module',
  `elmid` int(10) NOT NULL DEFAULT 0 COMMENT 'Resource ID',
  `version` int(10) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'inherit' COMMENT 'inherit,pending,draft,auto-draft,standby,private',
  `description` varchar(255) NOT NULL DEFAULT '',
  `content` mediumtext DEFAULT NULL,
  `editedon` int(20) NOT NULL DEFAULT 0,
  `editedby` int(10) NOT NULL DEFAULT 0,
  `submittedon` int(20) NOT NULL DEFAULT 0,
  `submittedby` int(10) NOT NULL DEFAULT 0,
  `approvedon` int(20) NOT NULL DEFAULT 0,
  `approvedby` int(10) NOT NULL DEFAULT 0,
  `pub_date` int(20) NOT NULL DEFAULT 0,
  `checksum` varchar(50) NOT NULL DEFAULT '0',
  PRIMARY KEY (`internalKey`),
  UNIQUE KEY `idx_revision` (`element`,`elmid`,`version`),
  KEY `status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains revision data.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_revision`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_revision` WRITE;
/*!40000 ALTER TABLE `modx_site_revision` DISABLE KEYS */;
INSERT INTO `modx_site_revision` VALUES
(1,'resource',5,1,'draft','','a:21:{s:9:\"pagetitle\";s:16:\"draft title five\";s:9:\"longtitle\";s:0:\"\";s:11:\"description\";s:0:\"\";s:5:\"alias\";s:0:\"\";s:9:\"published\";s:1:\"1\";s:6:\"parent\";s:1:\"2\";s:8:\"isfolder\";s:1:\"0\";s:9:\"introtext\";s:0:\"\";s:7:\"content\";s:10:\"draft body\";s:8:\"richtext\";s:1:\"1\";s:8:\"template\";s:1:\"2\";s:9:\"menuindex\";s:1:\"0\";s:10:\"searchable\";s:1:\"1\";s:9:\"cacheable\";s:1:\"1\";s:8:\"pub_date\";s:1:\"0\";s:10:\"unpub_date\";s:1:\"0\";s:9:\"menutitle\";s:0:\"\";s:8:\"hidemenu\";s:1:\"0\";s:4:\"type\";s:8:\"document\";s:11:\"contentType\";s:9:\"text/html\";s:13:\"content_dispo\";s:1:\"0\";}',1700000000,1,0,0,0,0,0,'0'),
(2,'resource',7,1,'standby','','a:21:{s:9:\"pagetitle\";s:16:\"draft title five\";s:9:\"longtitle\";s:0:\"\";s:11:\"description\";s:0:\"\";s:5:\"alias\";s:0:\"\";s:9:\"published\";s:1:\"1\";s:6:\"parent\";s:1:\"2\";s:8:\"isfolder\";s:1:\"0\";s:9:\"introtext\";s:0:\"\";s:7:\"content\";s:10:\"draft body\";s:8:\"richtext\";s:1:\"1\";s:8:\"template\";s:1:\"2\";s:9:\"menuindex\";s:1:\"0\";s:10:\"searchable\";s:1:\"1\";s:9:\"cacheable\";s:1:\"1\";s:8:\"pub_date\";s:1:\"0\";s:10:\"unpub_date\";s:1:\"0\";s:9:\"menutitle\";s:0:\"\";s:8:\"hidemenu\";s:1:\"0\";s:4:\"type\";s:8:\"document\";s:11:\"contentType\";s:9:\"text/html\";s:13:\"content_dispo\";s:1:\"0\";}',1700000000,1,0,0,0,0,2000000000,'0');
/*!40000 ALTER TABLE `modx_site_revision` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_snippets`
--

DROP TABLE IF EXISTS `modx_site_snippets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_snippets` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT 'Snippet',
  `editor_type` int(11) NOT NULL DEFAULT 0 COMMENT '0-plain text,1-rich text,2-code editor',
  `category` int(11) NOT NULL DEFAULT 0 COMMENT 'category id',
  `cache_type` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Cache option',
  `snippet` mediumtext DEFAULT NULL,
  `locked` tinyint(4) NOT NULL DEFAULT 0,
  `properties` text DEFAULT NULL COMMENT 'Default Properties',
  `error_reporting` varchar(8) NOT NULL DEFAULT 'inherit' COMMENT 'PHP error level override',
  `moduleguid` varchar(32) NOT NULL DEFAULT '' COMMENT 'GUID of module from which to import shared parameters',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains the site snippets.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_snippets`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_snippets` WRITE;
/*!40000 ALTER TABLE `modx_site_snippets` DISABLE KEYS */;
INSERT INTO `modx_site_snippets` VALUES
(1,'Ditto','<strong>2.1.4r2</strong> リソースの一覧を出力。ブログ・索引・目録・新着情報一覧・履歴一覧など',0,3,0,'\n/**\n * Ditto\n * \n * リソースの一覧を出力。ブログ・索引・目録・新着情報一覧・履歴一覧など\n *\n * @category 	snippet\n * @version 	2.1.4r2\n * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)\n * @internal	@properties \n * @internal	@modx_category Content\n * @internal    @installset base, sample\n */\n\nreturn @require MODX_BASE_PATH.\'assets/snippets/ditto/snippet.ditto.php\';\n',0,'','inherit',''),
(2,'eForm','<strong>1.5.1</strong> メール送信フォームなどに使える多機能フォームプロセッサー',0,4,0,'\n/**\n * eForm\n * \n * メール送信フォームなどに使える多機能フォームプロセッサー\n *\n * &sendAsText: メールの形式。既定（書かないとき）は 1 で、通知・控え・自動返信をすべてテキストで送る。\n *   HTML で送るときは &sendAsText=`0` を書く。report を含む値（report など）は通知と控えだけ、\n *   autotext を含む値は自動返信だけをテキストにし、ほかは HTML で送る\n *\n * @category 	snippet\n * @version 	1.5.1\n * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)\n * @internal	@modx_category Forms\n * @internal    @installset base, sample\n */\n\nreturn include MODX_BASE_PATH . \'assets/snippets/eform/snippet.eform.php\';\n',0,'','inherit',''),
(3,'TopicPath','<strong>2.3.1</strong> カスタマイズの自由度が高いパン屑リスト',0,5,0,'\n/**\n * TopicPath\n *\n * カスタマイズの自由度が高いパン屑リスト\n *\n * &showUnpublished=1（既定）: 非公開の文書を表示しているとき（view_unpublished 権限での確認時）は、\n *   非公開の文書もパン屑に含める。0 で常に非公開の文書を除外する\n *\n * &jsonld=1: パン屑の HTML の後ろに構造化データ（JSON-LD の BreadcrumbList）を付ける。既定は 0（出さない）。\n *   HTML と同じ段を、&order=r でもトップから出す。&limit で画面の段を省略（topicGap）したときも、全段を出す。\n *   段が 2 つに満たないとき、パン屑を出さないページでは出さない。\n *   \"@id\" は「そのページの URL#breadcrumb」。head の WebPage から次のように参照できる\n *     \"breadcrumb\": {\"@id\": \"そのページの URL#breadcrumb\"}\n *   microdata テーマと併用したときは、パン屑が二重になるので JSON-LD を出さず、システムログに警告を残す。\n *   手書きの構造化データですでに出しているときは、二重に出さないよう &jsonld を付けない。\n *   同じページで TopicPath を 2 回呼ぶときは、片方だけに &jsonld を付ける。\n *   新しく構造化データを使うなら、microdata テーマより JSON-LD をすすめる\n *\n * &stopIds=ID,ID: パン屑をその文書の手前で止める（その文書と、その下の段を出さない）。\n *   &stopIDs は非推奨の旧表記（使うとシステムログに警告を残す）。&stopIds に書き換える\n *\n * 書式（&tpl…）の中では [+url+]・[+title+]・[+desc+] と文書のフィールドのほか、\n * [+position+]（階層の位置。トップが 1。段を省略しても、&order=r でも変わらない）が使える\n *\n * @category	snippet\n * @version 	2.3.1\n * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)\n * @internal	@properties &theme=Theme;list;simple,list,ol,bootstrap,bootstrap5,microdata,raw;simple\n * @internal	@modx_category Navigation\n * @internal    @installset base, sample\n * @author  	yamamoto https://kyms.jp\n */\n\ninclude_once MODX_BASE_PATH . \'assets/snippets/topicpath/topicpath.class.inc.php\';\n$topicpath = new TopicPath();\nreturn $topicpath->getTopicPath();\n',0,'&theme=Theme;list;simple,list,ol,bootstrap,bootstrap5,microdata,raw;simple','inherit',''),
(4,'Wayfinder','<strong>2.1</strong> シンプルかつカスタマイズの自由度が高いメニュービルダー',0,5,0,'\n/**\n * Wayfinder\n * \n * シンプルかつカスタマイズの自由度が高いメニュービルダー\n *\n * @category 	snippet\n * @version 	2.1\n * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)\n * @internal	@properties\n * @internal	@modx_category Navigation\n * @internal    @installset base, sample\n */\n\nreturn require MODX_BASE_PATH.\'assets/snippets/wayfinder/snippet.wayfinder.php\';\n',0,'','inherit',''),
(5,'WebLogin','<strong>1.3</strong> ウェブユーザーのログインフォームスニペット',0,6,0,'\n/**\n * WebLogin\n * \n * ウェブユーザーのログインフォームスニペット\n *\n * @category 	snippet\n * @version 	1.3\n * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)\n * @internal	@properties &loginhomeid=Login Home Id;string; &logouthomeid=Logout Home Id;string; &logintext=Login Button Text;string; &logouttext=Logout Button Text;string; &tpl=Template;string;\n * @internal	@modx_category Login\n * @internal    @installset base\n */\n\nreturn include MODX_BASE_PATH . \'assets/snippets/weblogin/snippet.weblogin.php\';\n',0,'&loginhomeid=Login Home Id;string; &logouthomeid=Logout Home Id;string; &logintext=Login Button Text;string; &logouttext=Logout Button Text;string; &tpl=Template;string;','inherit',''),
(6,'p1070redir','redirect',0,0,0,'evo()->sendRedirect(evo()->makeUrl(1), 1); return \"\";',0,'','inherit','');
/*!40000 ALTER TABLE `modx_site_snippets` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_templates`
--

DROP TABLE IF EXISTS `modx_site_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_templates` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `templatename` varchar(50) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT 'Template',
  `editor_type` int(11) NOT NULL DEFAULT 0 COMMENT '0-plain text,1-rich text,2-code editor',
  `category` int(11) NOT NULL DEFAULT 0 COMMENT 'category id',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT 'url to icon file',
  `template_type` int(11) NOT NULL DEFAULT 0 COMMENT '0-page,1-content',
  `content` mediumtext NOT NULL,
  `parent` int(10) NOT NULL DEFAULT 0,
  `locked` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains the site templates.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_templates`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_templates` WRITE;
/*!40000 ALTER TABLE `modx_site_templates` DISABLE KEYS */;
INSERT INTO `modx_site_templates` VALUES
(1,'Minimal Template','Default minimal empty template',0,0,'',0,'<!DOCTYPE html>\n<html lang=\"ja\">\n<head>\n    <meta charset=\"[(modx_charset)]\">                <!--コンフィグ変数modx_charset-->\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n    <title>[*pagetitle*] | [(site_name)]</title> <!--リソース変数pagetitleとコンフィグ変数site_name-->\n    <base href=\"[(site_url)]\">                      <!--コンフィグ変数site_url-->\n</head>\n<body>\n    <h1>[*pagetitle*]</h1>                       <!--リソース変数pagetitle-->\n    [*content*]                                  <!--リソース変数content-->\n</body>\n</html>\n',0,0),
(2,'Bootstrap','<strong>1.0</strong> 学習用途向きのシンプルなテンプレート',0,1,'',0,'<!DOCTYPE html>\n<html lang=\"ja\">\n<head>\n    <base href=\"[(site_url)]\">\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>[*pagetitle*] - [(site_name)]</title>\n    <link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.3/dist/css/bootstrap.min.css\" rel=\"stylesheet\">\n    <style>\n        html {\n            font-size: 16px;\n            position: relative;\n            min-height: 100%;\n        }\n\n        body {\n            padding-top: 56px;\n            margin-bottom: 60px;\n            font-family: Roboto, \"Droid Sans\", \"Open Sans\", Arial, Helvetica, Meiryo, \"Hiragino Kaku Gothic ProN\", sans-serif;\n            font-size: 16px;\n        }\n\n        nav {\n            opacity: 0.9;\n            box-shadow: 0 5px 5px -8px rgba(0, 0, 0, 0.1);\n        }\n\n        .navbar-nav {\n            gap: 20px;\n        }\n\n        .breadcrumb {\n            background-color: #f8f9fa;\n            padding: 8px 15px;\n            border-radius: 4px;\n            font-size: 0.9rem;\n            margin-bottom: 15px;\n        }\n\n        .breadcrumb li {\n            display: inline;\n        }\n\n        .breadcrumb li a {\n            color: #007bff;\n            text-decoration: none;\n        }\n\n        .breadcrumb li a:hover {\n            text-decoration: underline;\n        }\n\n        .breadcrumb li + li::before {\n            content: \"\\203A\"; /* › */\n            color: #6c757d;\n            padding: 0 8px;\n        }\n\n        .jumbotron {\n            padding: 2rem 1rem;\n            margin-bottom: 2rem;\n            background-color: #e9ecef;\n            border-radius: .3rem;\n        }\n\n        .jumbotron h1 {\n            font-size: 2.5rem;\n            font-weight: bold;\n        }\n\n        .jumbotron p {\n            font-size: 1.25rem;\n            margin-bottom: 1.5rem;\n        }\n\n\n        .footer {\n            position: fixed;\n            bottom: 0;\n            width: 100%;\n            height: 65px;\n            background-color: #d5d5d5;\n        }\n\n        .footer > .container {\n            padding-right: 15px;\n            padding-left: 15px;\n        }\n    </style>\n</head>\n<body>\n<nav class=\"navbar navbar-expand-lg navbar-light bg-light fixed-top\">\n    <div class=\"container\">\n        <a class=\"navbar-brand\" href=\"[(site_url)]\">[(site_name)]</a>\n        <button class=\"navbar-toggler\" type=\"button\" data-bs-toggle=\"collapse\" data-bs-target=\"#gnavi\" aria-controls=\"gnavi\" aria-expanded=\"false\" aria-label=\"Toggle navigation\">\n            <span class=\"navbar-toggler-icon\"></span>\n        </button>\n        <div id=\"gnavi\" class=\"collapse navbar-collapse justify-content-end\">\n            [[Wayfinder?\n            &startId=0\n            &level=1\n            &outerClass=\'navbar-nav\'\n            ]]\n        </div>\n    </div>\n</nav>\n<@IF:[*id:is(\'[(site_start)]\')*]>\n<div class=\"jumbotron\">\n    <div class=\"container\">\n        <h1>[(site_name)]</h1>\n        <p>[(site_slogan)]</p>\n        <a class=\"btn btn-primary btn-lg\" href=\"[~8~]\" role=\"button\">Learn more &raquo;</a>\n    </div>\n</div>\n<@ELSE>\n<div class=\"container\">\n    <div class=\"page-header\">\n        [[TopicPath?theme=bootstrap]]\n        <h1>[*longtitle:ifempty(\'[*pagetitle*]\')*]</h1>\n    </div>\n</div>\n<@ENDIF>\n<div class=\"container\" style=\"padding-bottom:3em;\">\n    <div class=\"row\">\n        <@IF:[[Wayfinder?level=1&startId=parent]]>\n        <div class=\"col-sm-9\">\n            [*description:tpl(\'<p class=\"lead\">[+value+]</p>\')*]\n            [*content*]\n        </div>\n        <div class=\"col-sm-3\">[[Wayfinder?level=1&startId=parent&outerClass=\'nav nav-pills flex-column\']]</div>\n        <@ELSE>\n        <div class=\"col-lg-12\">\n            [*description:tpl(\'<p class=\"lead\">[+value+]</p>\')*]\n            [*content*]\n        </div>\n        <@ENDIF>\n    </div>\n</div>\n<div class=\"footer\">\n    <div class=\"container\">\n        <p class=\"text-center\" style=\"margin: 20px 0;\">(c)[[$_SERVER[\'REQUEST_TIME\']:dateformat(\'Y\')]] [(site_name)]</p>\n    </div>\n</div>\n<script src=\"https://cdn.jsdelivr.net/npm/bootstrap@5.3/dist/js/bootstrap.bundle.min.js\"></script>\n</body>\n</html>\n',0,0);
/*!40000 ALTER TABLE `modx_site_templates` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_tmplvar_access`
--

DROP TABLE IF EXISTS `modx_site_tmplvar_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_tmplvar_access` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `tmplvarid` int(10) NOT NULL DEFAULT 0,
  `documentgroup` int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for template variable access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_tmplvar_access`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_tmplvar_access` WRITE;
/*!40000 ALTER TABLE `modx_site_tmplvar_access` DISABLE KEYS */;
/*!40000 ALTER TABLE `modx_site_tmplvar_access` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_tmplvar_contentvalues`
--

DROP TABLE IF EXISTS `modx_site_tmplvar_contentvalues`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_tmplvar_contentvalues` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tmplvarid` int(10) NOT NULL DEFAULT 0 COMMENT 'Template Variable id',
  `contentid` int(10) NOT NULL DEFAULT 0 COMMENT 'Site Content Id',
  `value` mediumtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tmplvarid` (`tmplvarid`),
  KEY `idx_id` (`contentid`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Site Template Variables Content Values Link Table';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_tmplvar_contentvalues`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_tmplvar_contentvalues` WRITE;
/*!40000 ALTER TABLE `modx_site_tmplvar_contentvalues` DISABLE KEYS */;
INSERT INTO `modx_site_tmplvar_contentvalues` VALUES
(1,2,2,'inherited-from-doc2');
/*!40000 ALTER TABLE `modx_site_tmplvar_contentvalues` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_tmplvar_templates`
--

DROP TABLE IF EXISTS `modx_site_tmplvar_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_tmplvar_templates` (
  `tmplvarid` int(10) NOT NULL DEFAULT 0 COMMENT 'Template Variable id',
  `templateid` int(11) NOT NULL DEFAULT 0,
  `rank` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`tmplvarid`,`templateid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Site Template Variables Templates Link Table';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_tmplvar_templates`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_tmplvar_templates` WRITE;
/*!40000 ALTER TABLE `modx_site_tmplvar_templates` DISABLE KEYS */;
INSERT INTO `modx_site_tmplvar_templates` VALUES
(2,2,5);
/*!40000 ALTER TABLE `modx_site_tmplvar_templates` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_site_tmplvars`
--

DROP TABLE IF EXISTS `modx_site_tmplvars`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_site_tmplvars` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL DEFAULT '',
  `name` varchar(50) NOT NULL DEFAULT '',
  `caption` varchar(80) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  `editor_type` int(11) NOT NULL DEFAULT 0 COMMENT '0-plain text,1-rich text,2-code editor',
  `category` int(11) NOT NULL DEFAULT 0 COMMENT 'category id',
  `locked` tinyint(4) NOT NULL DEFAULT 0,
  `elements` text DEFAULT NULL,
  `rank` int(11) NOT NULL DEFAULT 0,
  `display` varchar(20) NOT NULL DEFAULT '' COMMENT 'Display Control',
  `display_params` text DEFAULT NULL COMMENT 'Display Control Properties',
  `default_text` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `indx_rank` (`rank`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Site Template Variables';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_site_tmplvars`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_site_tmplvars` WRITE;
/*!40000 ALTER TABLE `modx_site_tmplvars` DISABLE KEYS */;
INSERT INTO `modx_site_tmplvars` VALUES
(1,'text','キーワード','キーワード','キーワードの管理などに。',0,1,0,'',0,'','','MODX'),
(2,'text','p1070inh','p1070inh','',0,0,0,'',5,'','','@INHERIT');
/*!40000 ALTER TABLE `modx_site_tmplvars` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_system_cache`
--

DROP TABLE IF EXISTS `modx_system_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_system_cache` (
  `cache_id` int(20) NOT NULL AUTO_INCREMENT,
  `cache_section` varchar(245) NOT NULL DEFAULT '',
  `cache_key` varchar(245) NOT NULL DEFAULT '',
  `cache_value` mediumtext NOT NULL,
  `cache_timestamp` int(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`cache_id`),
  KEY `cache_section` (`cache_section`),
  KEY `cache_key` (`cache_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_system_cache`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_system_cache` WRITE;
/*!40000 ALTER TABLE `modx_system_cache` DISABLE KEYS */;
/*!40000 ALTER TABLE `modx_system_cache` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_system_eventnames`
--

DROP TABLE IF EXISTS `modx_system_eventnames`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_system_eventnames` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `service` tinyint(4) NOT NULL DEFAULT 0 COMMENT 'System Service number',
  `groupname` varchar(20) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1001 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='System Event Names.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_system_eventnames`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_system_eventnames` WRITE;
/*!40000 ALTER TABLE `modx_system_eventnames` DISABLE KEYS */;
INSERT INTO `modx_system_eventnames` VALUES
(1,'OnDocPublished',1,'Documents'),
(2,'OnDocUnPublished',1,'Documents'),
(3,'OnWebPagePrerender',5,''),
(4,'OnWebLogin',3,''),
(5,'OnBeforeWebLogout',3,''),
(6,'OnWebLogout',3,''),
(7,'OnWebSaveUser',3,''),
(8,'OnWebDeleteUser',3,''),
(9,'OnWebChangePassword',3,''),
(10,'OnWebCreateGroup',3,''),
(11,'OnManagerLogin',2,''),
(12,'OnBeforeManagerLogout',2,''),
(13,'OnManagerLogout',2,''),
(14,'OnManagerSaveUser',2,''),
(15,'OnManagerDeleteUser',2,''),
(16,'OnManagerChangePassword',2,''),
(17,'OnManagerCreateGroup',2,''),
(18,'OnBeforeCacheUpdate',4,''),
(19,'OnCacheUpdate',4,''),
(20,'OnLoadWebPageCache',4,''),
(21,'OnBeforeSaveWebPageCache',4,''),
(22,'OnChunkFormPrerender',1,'Chunks'),
(23,'OnChunkFormRender',1,'Chunks'),
(24,'OnBeforeChunkFormSave',1,'Chunks'),
(25,'OnChunkFormSave',1,'Chunks'),
(26,'OnBeforeChunkFormDelete',1,'Chunks'),
(27,'OnChunkFormDelete',1,'Chunks'),
(28,'OnDocFormPrerender',1,'Documents'),
(29,'OnDocFormRender',1,'Documents'),
(30,'OnBeforeDocFormSave',1,'Documents'),
(31,'OnDocFormSave',1,'Documents'),
(32,'OnBeforeDocFormDelete',1,'Documents'),
(33,'OnDocFormDelete',1,'Documents'),
(34,'OnPluginFormPrerender',1,'Plugins'),
(35,'OnPluginFormRender',1,'Plugins'),
(36,'OnBeforePluginFormSave',1,'Plugins'),
(37,'OnPluginFormSave',1,'Plugins'),
(38,'OnBeforePluginFormDelete',1,'Plugins'),
(39,'OnPluginFormDelete',1,'Plugins'),
(40,'OnSnipFormPrerender',1,'Snippets'),
(41,'OnSnipFormRender',1,'Snippets'),
(42,'OnBeforeSnipFormSave',1,'Snippets'),
(43,'OnSnipFormSave',1,'Snippets'),
(44,'OnBeforeSnipFormDelete',1,'Snippets'),
(45,'OnSnipFormDelete',1,'Snippets'),
(46,'OnTempFormPrerender',1,'Templates'),
(47,'OnTempFormRender',1,'Templates'),
(48,'OnBeforeTempFormSave',1,'Templates'),
(49,'OnTempFormSave',1,'Templates'),
(50,'OnBeforeTempFormDelete',1,'Templates'),
(51,'OnTempFormDelete',1,'Templates'),
(52,'OnTVFormPrerender',1,'Template Variables'),
(53,'OnTVFormRender',1,'Template Variables'),
(54,'OnBeforeTVFormSave',1,'Template Variables'),
(55,'OnTVFormSave',1,'Template Variables'),
(56,'OnBeforeTVFormDelete',1,'Template Variables'),
(57,'OnTVFormDelete',1,'Template Variables'),
(58,'OnUserFormPrerender',1,'Users'),
(59,'OnUserFormRender',1,'Users'),
(60,'OnBeforeUserFormSave',1,'Users'),
(61,'OnUserFormSave',1,'Users'),
(62,'OnBeforeUserFormDelete',1,'Users'),
(63,'OnUserFormDelete',1,'Users'),
(64,'OnWUsrFormPrerender',1,'Web Users'),
(65,'OnWUsrFormRender',1,'Web Users'),
(66,'OnBeforeWUsrFormSave',1,'Web Users'),
(67,'OnWUsrFormSave',1,'Web Users'),
(68,'OnBeforeWUsrFormDelete',1,'Web Users'),
(69,'OnWUsrFormDelete',1,'Web Users'),
(70,'OnSiteRefresh',1,''),
(71,'OnFileManagerUpload',2,''),
(72,'OnModFormPrerender',1,'Modules'),
(73,'OnModFormRender',1,'Modules'),
(74,'OnBeforeModFormDelete',1,'Modules'),
(75,'OnModFormDelete',1,'Modules'),
(76,'OnBeforeModFormSave',1,'Modules'),
(77,'OnModFormSave',1,'Modules'),
(78,'OnBeforeWebLogin',3,''),
(79,'OnWebAuthentication',3,''),
(80,'OnBeforeManagerLogin',2,''),
(81,'OnManagerAuthentication',2,''),
(82,'OnSiteSettingsRender',1,'System Settings'),
(83,'OnFriendlyURLSettingsRender',1,'System Settings'),
(84,'OnUserSettingsRender',1,'System Settings'),
(85,'OnInterfaceSettingsRender',1,'System Settings'),
(86,'OnMiscSettingsRender',1,'System Settings'),
(87,'OnRichTextEditorRegister',1,'RichText Editor'),
(88,'OnRichTextEditorInit',1,'RichText Editor'),
(89,'OnManagerPageInit',2,''),
(90,'OnWebPageInit',5,''),
(91,'OnLoadWebDocument',5,''),
(92,'OnParseDocument',5,''),
(93,'OnManagerLoginFormRender',2,''),
(94,'OnWebPageComplete',5,''),
(95,'OnLogPageHit',5,''),
(96,'OnBeforeManagerPageInit',2,''),
(97,'OnBeforeEmptyTrash',1,'Documents'),
(98,'OnEmptyTrash',1,'Documents'),
(99,'OnManagerLoginFormPrerender',2,''),
(100,'OnStripAlias',1,'Documents'),
(101,'OnLoadDocumentObject',5,''),
(102,'OnBeforeDocFormUnDelete',1,'Documents'),
(103,'OnDocFormUnDelete',1,'Documents'),
(104,'OnBeforeGetDocID',5,''),
(200,'OnCreateDocGroup',1,'Documents'),
(201,'OnManagerWelcomePrerender',2,''),
(202,'OnManagerWelcomeHome',2,''),
(203,'OnManagerWelcomeRender',2,''),
(204,'OnBeforeDocDuplicate',1,'Documents'),
(205,'OnDocDuplicate',1,'Documents'),
(206,'OnManagerMainFrameHeaderHTMLBlock',2,''),
(207,'OnManagerPreFrameLoader',2,''),
(208,'OnManagerFrameLoader',2,''),
(209,'OnManagerTreeInit',2,''),
(210,'OnManagerTreePrerender',2,''),
(211,'OnManagerTreeRender',2,''),
(212,'OnSystemSettingsRender',1,'System Settings'),
(213,'OnManagerNodePrerender',2,''),
(214,'OnManagerNodeRender',2,''),
(215,'OnDocListRender',1,'Documents'),
(216,'OnDocListPrerender',1,'Documents'),
(300,'OnMakeUrl',1,''),
(301,'OnExportPreExec',2,''),
(302,'OnExportExec',2,''),
(303,'OnGetConfig',1,''),
(304,'OnCallChunk',1,'Chunks'),
(305,'OnFileBrowserUpload',2,''),
(999,'OnPageUnauthorized',1,''),
(1000,'OnPageNotFound',1,'');
/*!40000 ALTER TABLE `modx_system_eventnames` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_system_settings`
--

DROP TABLE IF EXISTS `modx_system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_system_settings` (
  `setting_name` varchar(50) NOT NULL DEFAULT '',
  `setting_value` text DEFAULT NULL,
  PRIMARY KEY (`setting_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains Content Manager settings.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_system_settings`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_system_settings` WRITE;
/*!40000 ALTER TABLE `modx_system_settings` DISABLE KEYS */;
INSERT INTO `modx_system_settings` VALUES
('after_save_default','close'),
('allow_duplicate_alias','0'),
('allow_mgr2web','0'),
('automatic_alias','2'),
('automatic_optimize','1'),
('auto_menuindex','1'),
('auto_pub_date','0'),
('auto_sleep_user','365'),
('auto_template_logic','system'),
('base_url','/'),
('blocked_minutes','10'),
('cache_default','1'),
('cache_type','1'),
('captcha_words','maguro,toro,tako,ika,hotate,awabi,kazunoko,ebi,kani,uni,iwashi,aji,saba,tamago,negitoro,tekka,hamachi,sanma,sake,tai,buri,hirame,unagi,anago,amaebi,ikura,kanpachi,syako'),
('clean_uploaded_filename','0'),
('conditional_get','0'),
('convert_datauri_to_file','1'),
('custom_contenttype','application/rss+xml,application/pdf,application/vnd.ms-word,application/vnd.ms-excel,text/html,text/css,text/xml,text/javascript,text/plain,application/json'),
('datepicker_offset','-10'),
('datetime_format','YYYY/mm/dd'),
('default_role','2'),
('default_template','2'),
('disable_cache_at_login','1'),
('docid_incrmnt_method','0'),
('doc_encoding','UTF-8'),
('editor_css_path',''),
('editor_css_selectors',''),
('emailsender','admin@example.com'),
('emailsubject','サイトからのお知らせ'),
('email_method','mail'),
('enable_bindings','0'),
('enable_draft','0'),
('error_page','4'),
('error_reporting','1'),
('export_dir','[(base_path)]temp/export/'),
('failed_login_attempts','5'),
('fe_editor_lang','japanese-utf8'),
('filemanager_path','/var/www/html/content/files/'),
('fixed_site_url','http://127.0.0.44/'),
('friendly_alias_urls','1'),
('friendly_urls','1'),
('friendly_url_prefix',''),
('friendly_url_suffix','.html'),
('image_limit_width',''),
('individual_cache','0'),
('legacy_cache','0'),
('limit_by_container','100'),
('make_folders','1'),
('manager_direction','ltr'),
('manager_docs_orderby','isfolder desc, publishedon desc, editedon desc, id desc'),
('manager_language','japanese-utf8'),
('manager_theme','RevoClassic'),
('manager_treepane_trim_title','1'),
('manager_tree_narrow','0'),
('modxmailer_log','0'),
('modx_charset','UTF-8'),
('new_file_permissions','0644'),
('new_folder_permissions','0755'),
('number_of_logs','100'),
('number_of_results','20'),
('old_template',''),
('publish_default','1'),
('pwd_hash_algo','UNCRYPT'),
('rb_base_dir','[(base_path)]content/'),
('rb_base_url','content/'),
('rb_webuser','0'),
('recent_update','1796530190'),
('remember_last_tab','1'),
('resource_tree_node_name','pagetitle'),
('resource_tree_show_deleted_default','0'),
('resource_tree_sortby_default','menuindex'),
('rss_url_news','https://feeds2.feedburner.com/modxjp'),
('rss_url_security','https://feeds2.feedburner.com/modxjpsec'),
('sanitize_gpc','1'),
('search_default','1'),
('send_errormail','3'),
('session.cookie.lifetime','604800'),
('settings_version','1.3.0J'),
('site_id','6b14e00a9d92f'),
('site_name','My MODX Site'),
('site_slogan','ここにサイトのスローガン文を表示します。'),
('site_start','1'),
('site_status','1'),
('site_timezone','Asia/Tokyo'),
('site_unavailable_message','サイトは現在メンテナンス中です。しばらくお待ちください。'),
('site_unavailable_page',''),
('smtp_auth','0'),
('smtp_host','smtp.example.com'),
('smtp_port','25'),
('smtp_secure',''),
('smtp_username','admin@example.com'),
('snapshot_path','[(base_path)]temp/backup/'),
('strip_image_paths','0'),
('suffix_mode','1'),
('system_log_keep_days','90'),
('theme_refresher',''),
('tinymce7_body_class',''),
('tinymce7_body_id',''),
('tinymce7_css_selectors',''),
('tinymce7_entermode',''),
('tinymce7_keep_scripts','0'),
('tinymce7_link_rel',''),
('tinymce7_menubar','0'),
('tinymce7_sandbox_iframes','1'),
('tinymce7_template_category',''),
('tinymce7_template_chunks',''),
('tinymce7_template_docs',''),
('tinymce7_toolbar','1'),
('tinymce7_toolbar_preset','standard'),
('topmenu_element','element_management,manage_files'),
('topmenu_reports','site_schedule,eventlog_viewer,view_logging,view_sysinfo'),
('topmenu_security','user_manage,web_user_manage,role_manage,manager_permissions,web_permissions,remove_locks'),
('topmenu_site','home,preview,refresh_site,search,resource_list,add_resource,add_weblink'),
('topmenu_tools','bk_manager,export_site,edit_settings'),
('topmenu_user','change_user_pf,change_password'),
('top_howmany','10'),
('track_visitors','0'),
('tree_page_click','auto'),
('tree_pane_open_default','1'),
('tree_show_protected','0'),
('tvs_below_content','0'),
('udperms_allowroot','0'),
('unauthorized_page','1'),
('upload_files','aac,css,csv,doc,docx,gz,gzip,htm,html,js,ods,odp,odt,pdf,ppt,pptx,rar,tar,tgz,txt,xls,xlsx,xml,z,zip'),
('upload_images','bmp,ico,gif,jpeg,jpg,png,svg,psd,tif,tiff'),
('upload_maxsize',''),
('upload_media','au,avi,mp3,mp4,mpeg,mpg,wav,wmv'),
('use_alias_path','1'),
('use_browser','1'),
('use_captcha','0'),
('use_editor','1'),
('use_udperms','0'),
('warning_visibility','2'),
('webpwdreminder_message','こんにちは [+username+] さん\r\n\r\nパスワードを有効にするためには、下記のリンクをクリックしてください。\r\n\r\n[+surl+]\r\n\r\n処理完了後、下記のパスワードをログインに使用できるようになります。\r\n\r\nパスワード:[+password+]\r\n\r\nこのメールに覚えが無いときは無視してください。\r\n\r\n以上、よろしくお願いします。\r\nサイト管理者より'),
('websignupemail_message','こんにちは [+username+] さん\r\n\r\n「[(site_name)] ( [(site_url)] )」へのログイン情報について下記のとおりお知らせします。\r\n\r\nログイン名: [+username+]\r\nパスワード: [+password+]\r\n\r\n [(site_name)]へログインすれば、自分のパスワードは自由に変更できます。\r\n\r\n以上、よろしくお願いします。\r\nサイト管理者より'),
('which_editor','TinyMCE7');
/*!40000 ALTER TABLE `modx_system_settings` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_user_attributes`
--

DROP TABLE IF EXISTS `modx_user_attributes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_user_attributes` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `internalKey` int(10) NOT NULL DEFAULT 0,
  `fullname` varchar(100) NOT NULL DEFAULT '',
  `role` int(10) NOT NULL DEFAULT 0,
  `email` varchar(100) NOT NULL DEFAULT '',
  `phone` varchar(100) NOT NULL DEFAULT '',
  `mobilephone` varchar(100) NOT NULL DEFAULT '',
  `blocked` int(1) NOT NULL DEFAULT 0,
  `blockeduntil` int(11) NOT NULL DEFAULT 0,
  `blockedafter` int(11) NOT NULL DEFAULT 0,
  `logincount` int(11) NOT NULL DEFAULT 0,
  `lastlogin` int(11) NOT NULL DEFAULT 0,
  `thislogin` int(11) NOT NULL DEFAULT 0,
  `failedlogincount` int(10) NOT NULL DEFAULT 0,
  `sessionid` varchar(100) NOT NULL DEFAULT '',
  `dob` int(10) NOT NULL DEFAULT 0,
  `gender` int(1) NOT NULL DEFAULT 0 COMMENT '0 - unknown, 1 - Male 2 - female 3 - other',
  `country` varchar(5) NOT NULL DEFAULT '',
  `street` varchar(255) NOT NULL DEFAULT '',
  `city` varchar(255) NOT NULL DEFAULT '',
  `state` varchar(25) NOT NULL DEFAULT '',
  `zip` varchar(25) NOT NULL DEFAULT '',
  `fax` varchar(100) NOT NULL DEFAULT '',
  `photo` varchar(255) NOT NULL DEFAULT '' COMMENT 'link to photo',
  `comment` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `userid` (`internalKey`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains information about the backend users.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_user_attributes`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_user_attributes` WRITE;
/*!40000 ALTER TABLE `modx_user_attributes` DISABLE KEYS */;
INSERT INTO `modx_user_attributes` VALUES
(1,1,'admin',2,'admin@example.com','','',0,0,0,3,1796530193,1796530195,0,'dcd84bf3869e552623e22b915f59c726',0,0,'','','','','','','',''),
(2,2,'Editor',3,'editor@example.com','','',0,0,0,0,0,0,0,'',0,0,'','','','','','','',NULL);
/*!40000 ALTER TABLE `modx_user_attributes` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_user_roles`
--

DROP TABLE IF EXISTS `modx_user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_user_roles` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  `frames` int(1) NOT NULL DEFAULT 0,
  `home` int(1) NOT NULL DEFAULT 0,
  `view_document` int(1) NOT NULL DEFAULT 0,
  `new_document` int(1) NOT NULL DEFAULT 0,
  `save_document` int(1) NOT NULL DEFAULT 0,
  `move_document` int(1) NOT NULL DEFAULT 0,
  `publish_document` int(1) NOT NULL DEFAULT 0,
  `delete_document` int(1) NOT NULL DEFAULT 0,
  `empty_trash` int(1) NOT NULL DEFAULT 0,
  `action_ok` int(1) NOT NULL DEFAULT 0,
  `logout` int(1) NOT NULL DEFAULT 0,
  `help` int(1) NOT NULL DEFAULT 0,
  `new_user` int(1) NOT NULL DEFAULT 0,
  `edit_user` int(1) NOT NULL DEFAULT 0,
  `logs` int(1) NOT NULL DEFAULT 0,
  `edit_parser` int(1) NOT NULL DEFAULT 0,
  `save_parser` int(1) NOT NULL DEFAULT 0,
  `edit_template` int(1) NOT NULL DEFAULT 0,
  `settings` int(1) NOT NULL DEFAULT 0,
  `credits` int(1) NOT NULL DEFAULT 0,
  `new_template` int(1) NOT NULL DEFAULT 0,
  `save_template` int(1) NOT NULL DEFAULT 0,
  `delete_template` int(1) NOT NULL DEFAULT 0,
  `edit_snippet` int(1) NOT NULL DEFAULT 0,
  `new_snippet` int(1) NOT NULL DEFAULT 0,
  `save_snippet` int(1) NOT NULL DEFAULT 0,
  `delete_snippet` int(1) NOT NULL DEFAULT 0,
  `edit_chunk` int(1) NOT NULL DEFAULT 0,
  `new_chunk` int(1) NOT NULL DEFAULT 0,
  `save_chunk` int(1) NOT NULL DEFAULT 0,
  `delete_chunk` int(1) NOT NULL DEFAULT 0,
  `empty_cache` int(1) NOT NULL DEFAULT 0,
  `edit_document` int(1) NOT NULL DEFAULT 0,
  `change_password` int(1) NOT NULL DEFAULT 0,
  `error_dialog` int(1) NOT NULL DEFAULT 0,
  `about` int(1) NOT NULL DEFAULT 0,
  `file_manager` int(1) NOT NULL DEFAULT 0,
  `file_upload` int(1) NOT NULL DEFAULT 0,
  `save_user` int(1) NOT NULL DEFAULT 0,
  `delete_user` int(1) NOT NULL DEFAULT 0,
  `save_password` int(11) NOT NULL DEFAULT 0,
  `edit_role` int(1) NOT NULL DEFAULT 0,
  `save_role` int(1) NOT NULL DEFAULT 0,
  `delete_role` int(1) NOT NULL DEFAULT 0,
  `new_role` int(1) NOT NULL DEFAULT 0,
  `access_permissions` int(1) NOT NULL DEFAULT 0,
  `bk_manager` int(1) NOT NULL DEFAULT 0,
  `new_plugin` int(1) NOT NULL DEFAULT 0,
  `edit_plugin` int(1) NOT NULL DEFAULT 0,
  `save_plugin` int(1) NOT NULL DEFAULT 0,
  `delete_plugin` int(1) NOT NULL DEFAULT 0,
  `new_module` int(1) NOT NULL DEFAULT 0,
  `edit_module` int(1) NOT NULL DEFAULT 0,
  `save_module` int(1) NOT NULL DEFAULT 0,
  `delete_module` int(1) NOT NULL DEFAULT 0,
  `exec_module` int(1) NOT NULL DEFAULT 0,
  `view_eventlog` int(1) NOT NULL DEFAULT 0,
  `delete_eventlog` int(1) NOT NULL DEFAULT 0,
  `new_web_user` int(1) NOT NULL DEFAULT 0,
  `edit_web_user` int(1) NOT NULL DEFAULT 0,
  `save_web_user` int(1) NOT NULL DEFAULT 0,
  `delete_web_user` int(1) NOT NULL DEFAULT 0,
  `web_access_permissions` int(1) NOT NULL DEFAULT 0,
  `view_unpublished` int(1) NOT NULL DEFAULT 0,
  `export_static` int(1) NOT NULL DEFAULT 0,
  `remove_locks` int(1) NOT NULL DEFAULT 0,
  `view_schedule` int(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains information describing the user roles.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_user_roles`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_user_roles` WRITE;
/*!40000 ALTER TABLE `modx_user_roles` DISABLE KEYS */;
INSERT INTO `modx_user_roles` VALUES
(1,'Administrator','Site administrators have full access to all functions',1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1),
(2,'ウェブマスター','全ての権限を持ちます。ロール編集権限を持つため必要に応じて特権ロールに昇格できます。',1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1),
(3,'投稿担当者','Limited to managing content',1,1,1,1,1,1,1,1,0,1,1,1,0,0,0,0,0,0,0,1,0,0,0,0,0,0,0,1,0,1,0,1,1,1,1,1,1,1,0,0,1,0,0,0,0,0,0,0,0,0,0,0,0,0,0,1,0,0,0,0,0,0,0,1,0,1,1);
/*!40000 ALTER TABLE `modx_user_roles` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_user_settings`
--

DROP TABLE IF EXISTS `modx_user_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_user_settings` (
  `user` int(11) NOT NULL,
  `setting_name` varchar(50) NOT NULL DEFAULT '',
  `setting_value` text DEFAULT NULL,
  PRIMARY KEY (`user`,`setting_name`),
  KEY `setting_name` (`setting_name`),
  KEY `user` (`user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains backend user settings.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_user_settings`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_user_settings` WRITE;
/*!40000 ALTER TABLE `modx_user_settings` DISABLE KEYS */;
INSERT INTO `modx_user_settings` VALUES
(1,'auth_token','p1070tokenp1070token');
/*!40000 ALTER TABLE `modx_user_settings` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_web_groups`
--

DROP TABLE IF EXISTS `modx_web_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_web_groups` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `webgroup` int(10) NOT NULL DEFAULT 0,
  `webuser` int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ix_group_user` (`webgroup`,`webuser`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for web access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_web_groups`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_web_groups` WRITE;
/*!40000 ALTER TABLE `modx_web_groups` DISABLE KEYS */;
/*!40000 ALTER TABLE `modx_web_groups` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_web_user_attributes`
--

DROP TABLE IF EXISTS `modx_web_user_attributes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_web_user_attributes` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `internalKey` int(10) NOT NULL DEFAULT 0,
  `fullname` varchar(100) NOT NULL DEFAULT '',
  `role` int(10) NOT NULL DEFAULT 0,
  `email` varchar(100) NOT NULL DEFAULT '',
  `phone` varchar(100) NOT NULL DEFAULT '',
  `mobilephone` varchar(100) NOT NULL DEFAULT '',
  `blocked` int(1) NOT NULL DEFAULT 0,
  `blockeduntil` int(11) NOT NULL DEFAULT 0,
  `blockedafter` int(11) NOT NULL DEFAULT 0,
  `logincount` int(11) NOT NULL DEFAULT 0,
  `lastlogin` int(11) NOT NULL DEFAULT 0,
  `thislogin` int(11) NOT NULL DEFAULT 0,
  `failedlogincount` int(10) NOT NULL DEFAULT 0,
  `sessionid` varchar(100) NOT NULL DEFAULT '',
  `dob` int(10) NOT NULL DEFAULT 0,
  `gender` int(1) NOT NULL DEFAULT 0 COMMENT '0 - unknown, 1 - Male 2 - female 3 - other',
  `country` varchar(25) NOT NULL DEFAULT '',
  `street` varchar(255) NOT NULL DEFAULT '',
  `city` varchar(255) NOT NULL DEFAULT '',
  `state` varchar(25) NOT NULL DEFAULT '',
  `zip` varchar(25) NOT NULL DEFAULT '',
  `fax` varchar(100) NOT NULL DEFAULT '',
  `photo` varchar(255) NOT NULL DEFAULT '' COMMENT 'link to photo',
  `comment` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `userid` (`internalKey`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains information for web users.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_web_user_attributes`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_web_user_attributes` WRITE;
/*!40000 ALTER TABLE `modx_web_user_attributes` DISABLE KEYS */;
INSERT INTO `modx_web_user_attributes` VALUES
(1,1,'p1070 web',0,'web@example.com','','',0,0,0,0,0,0,0,'',0,0,'','','','','','','',NULL);
/*!40000 ALTER TABLE `modx_web_user_attributes` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_web_user_settings`
--

DROP TABLE IF EXISTS `modx_web_user_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_web_user_settings` (
  `webuser` int(11) NOT NULL,
  `setting_name` varchar(50) NOT NULL DEFAULT '',
  `setting_value` text DEFAULT NULL,
  PRIMARY KEY (`webuser`,`setting_name`),
  KEY `setting_name` (`setting_name`),
  KEY `webuserid` (`webuser`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains web user settings.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_web_user_settings`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_web_user_settings` WRITE;
/*!40000 ALTER TABLE `modx_web_user_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `modx_web_user_settings` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_web_users`
--

DROP TABLE IF EXISTS `modx_web_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_web_users` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL DEFAULT '',
  `password` varchar(100) NOT NULL DEFAULT '',
  `cachepwd` varchar(100) NOT NULL DEFAULT '' COMMENT 'Store new unconfirmed password',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_web_users`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_web_users` WRITE;
/*!40000 ALTER TABLE `modx_web_users` DISABLE KEYS */;
INSERT INTO `modx_web_users` VALUES
(1,'p1070web','x','');
/*!40000 ALTER TABLE `modx_web_users` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_webgroup_access`
--

DROP TABLE IF EXISTS `modx_webgroup_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_webgroup_access` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `webgroup` int(10) NOT NULL DEFAULT 0,
  `documentgroup` int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for web access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_webgroup_access`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_webgroup_access` WRITE;
/*!40000 ALTER TABLE `modx_webgroup_access` DISABLE KEYS */;
INSERT INTO `modx_webgroup_access` VALUES
(1,1,1);
/*!40000 ALTER TABLE `modx_webgroup_access` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `modx_webgroup_names`
--

DROP TABLE IF EXISTS `modx_webgroup_names`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modx_webgroup_names` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC COMMENT='Contains data used for web access permissions.';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `modx_webgroup_names`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `modx_webgroup_names` WRITE;
/*!40000 ALTER TABLE `modx_webgroup_names` DISABLE KEYS */;
INSERT INTO `modx_webgroup_names` VALUES
(1,'p1070wg');
/*!40000 ALTER TABLE `modx_webgroup_names` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

-- Dump completed on 2026-12-06  4:29:44
