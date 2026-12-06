SET sql_mode='';
-- 文書: 20〜22 ゴミ箱、23 非公開、24 [[$_REQUEST]] のタグ、25 ウェブリンク、26 期限切れ、27 移動・公開の対象、28 子の無い通常の文書
INSERT INTO modx_site_content (id,type,contentType,pagetitle,alias,published,parent,isfolder,content,template,menuindex,searchable,cacheable,createdby,createdon,editedby,editedon,deleted,deletedon,deletedby,publishedon,pub_date,unpub_date) VALUES
(20,'document','text/html','p1070 trash A','p1070-trash-a',0,0,0,'a',2,20,1,1,1,1700000000,1,1700000000,1,1700000100,1,0,0,0),
(21,'document','text/html','p1070 trash B','p1070-trash-b',0,0,0,'b',2,21,1,1,1,1700000000,1,1700000000,1,1700000200,1,0,0,0),
(22,'document','text/html','p1070 trash C','p1070-trash-c',0,0,0,'c',2,22,1,1,1,1700000000,1,1700000000,1,1700000300,1,0,0,0),
(23,'document','text/html','p1070 unpublished','p1070-unpub',0,0,0,'unpub',2,23,1,1,1,1700000000,1,1700000000,0,0,0,0,0,0),
(24,'document','text/html','p1070 request tag','p1070-req',1,0,0,'REQ=[[$_REQUEST[p1070]]]=END',0,24,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,0),
(25,'reference','text/html','p1070 weblink','p1070-link',1,0,0,'https://example.com/path',0,25,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,0),
(26,'document','text/html','p1070 expired','p1070-expired',1,0,0,'EXPIRED-BODY',0,26,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,1700000100),
(27,'document','text/html','p1070 target','p1070-target',1,0,0,'target',2,27,1,1,1,1700000000,1,1700000000,0,0,0,1700000000,0,0),
(28,'document','text/html','p1070 plain','p1070-plain',1,0,0,'plain',2,28,1,1,1,1700000000,1,1700000000,0,0,0,1700000000,0,0);
-- TV の @INHERIT（親の値を受け継ぐ）
INSERT INTO modx_site_tmplvars (id,type,name,caption,description,default_text,elements,display,display_params,rank) VALUES
(2,'text','p1070inh','p1070inh','','@INHERIT','','','',5);
INSERT INTO modx_site_tmplvar_templates (tmplvarid,templateid,rank) VALUES (2,2,5);
INSERT INTO modx_site_tmplvar_contentvalues (tmplvarid,contentid,value) VALUES (2,2,'inherited-from-doc2');
-- ツリーのイベントへ渡る値を見るプローブ
INSERT INTO modx_site_plugins (id,name,description,plugincode,properties,disabled) VALUES
(5,'p1070probe','probe',CONCAT('$e = evo()->event; $e->output(''<!--P1070 '' . $e->name . '' '' . json_encode($e->params) . ''-->'');'),'',0);
INSERT INTO modx_site_plugin_events (pluginid,evtid,priority) VALUES (5,209,0),(5,210,0),(5,211,0);
-- アクセス権: ユーザーグループ・リソースグループ・Web グループ
INSERT INTO modx_membergroup_names (id,name) VALUES (1,'p1070ug');
INSERT INTO modx_documentgroup_names (id,name) VALUES (1,'p1070dg');
INSERT INTO modx_membergroup_access (id,membergroup,documentgroup) VALUES (1,1,1);
INSERT INTO modx_webgroup_names (id,name) VALUES (1,'p1070wg');
INSERT INTO modx_webgroup_access (id,webgroup,documentgroup) VALUES (1,1,1);
INSERT INTO modx_web_users (id,username,password,cachepwd) VALUES (1,'p1070web','x','');
INSERT INTO modx_web_user_attributes (internalKey,fullname,role,email) VALUES (1,'p1070 web',0,'web@example.com');
-- モジュールの依存関係
INSERT INTO modx_site_module_depobj (id,module,resource,type) VALUES (1,1,1,40),(2,1,1,30);
-- 自動ログインのトークン
INSERT INTO modx_user_settings (user,setting_name,setting_value) VALUES (1,'auth_token','p1070tokenp1070token');
-- 下書き: 文書 5 に下書き（draft）、文書 7 に公開予約中の下書き（standby）
INSERT INTO modx_site_revision (element,elmid,version,status,description,content,editedon,editedby,pub_date,checksum) VALUES
('resource',5,1,'draft','',UNHEX('613a32313a7b733a393a22706167657469746c65223b733a31363a226472616674207469746c652066697665223b733a393a226c6f6e677469746c65223b733a303a22223b733a31313a226465736372697074696f6e223b733a303a22223b733a353a22616c696173223b733a303a22223b733a393a227075626c6973686564223b733a313a2231223b733a363a22706172656e74223b733a313a2232223b733a383a226973666f6c646572223b733a313a2230223b733a393a22696e74726f74657874223b733a303a22223b733a373a22636f6e74656e74223b733a31303a22647261667420626f6479223b733a383a227269636874657874223b733a313a2231223b733a383a2274656d706c617465223b733a313a2232223b733a393a226d656e75696e646578223b733a313a2230223b733a31303a2273656172636861626c65223b733a313a2231223b733a393a22636163686561626c65223b733a313a2231223b733a383a227075625f64617465223b733a313a2230223b733a31303a22756e7075625f64617465223b733a313a2230223b733a393a226d656e757469746c65223b733a303a22223b733a383a22686964656d656e75223b733a313a2230223b733a343a2274797065223b733a383a22646f63756d656e74223b733a31313a22636f6e74656e7454797065223b733a393a22746578742f68746d6c223b733a31333a22636f6e74656e745f646973706f223b733a313a2230223b7d'),1700000000,1,0,'0'),
('resource',7,1,'standby','',UNHEX('613a32313a7b733a393a22706167657469746c65223b733a31363a226472616674207469746c652066697665223b733a393a226c6f6e677469746c65223b733a303a22223b733a31313a226465736372697074696f6e223b733a303a22223b733a353a22616c696173223b733a303a22223b733a393a227075626c6973686564223b733a313a2231223b733a363a22706172656e74223b733a313a2232223b733a383a226973666f6c646572223b733a313a2230223b733a393a22696e74726f74657874223b733a303a22223b733a373a22636f6e74656e74223b733a31303a22647261667420626f6479223b733a383a227269636874657874223b733a313a2231223b733a383a2274656d706c617465223b733a313a2232223b733a393a226d656e75696e646578223b733a313a2230223b733a31303a2273656172636861626c65223b733a313a2231223b733a393a22636163686561626c65223b733a313a2231223b733a383a227075625f64617465223b733a313a2230223b733a31303a22756e7075625f64617465223b733a313a2230223b733a393a226d656e757469746c65223b733a303a22223b733a383a22686964656d656e75223b733a313a2230223b733a343a2274797065223b733a383a22646f63756d656e74223b733a31313a22636f6e74656e7454797065223b733a393a22746578742f68746d6c223b733a31333a22636f6e74656e745f646973706f223b733a313a2230223b7d'),1700000000,1,2000000000,'0');
-- 公開側の転送を試すスニペット（sendRedirect の 2 つ目の引数 1 = err を数える）
INSERT INTO modx_site_snippets (id,name,description,snippet,properties) VALUES
(6,'p1070redir','redirect','evo()->sendRedirect(evo()->makeUrl(1), 1); return "";','');
INSERT INTO modx_site_content (id,type,contentType,pagetitle,alias,published,parent,isfolder,content,template,menuindex,searchable,cacheable,createdby,createdon,editedby,editedon,deleted,deletedon,deletedby,publishedon,pub_date,unpub_date) VALUES
(29,'document','text/html','p1070 redirect','p1070-redir',1,0,0,'[[p1070redir]]',0,29,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,0);
-- 公開側のスニペットを呼ぶ文書: 30 Ditto（request）、31 Ditto（dateFilter）、32 Ditto（json）、33 WebLogin
INSERT INTO modx_site_content (id,type,contentType,pagetitle,alias,published,parent,isfolder,content,template,menuindex,searchable,cacheable,createdby,createdon,editedby,editedon,deleted,deletedon,deletedby,publishedon,pub_date,unpub_date) VALUES
(30,'document','text/html','p1070 ditto request','p1070-ditto-req',1,0,0,'[[Ditto? &parents=`2` &extenders=`request` &display=`2` &orderBy=`menuindex ASC` &tpl=`@CODE:<li>[+pagetitle+]</li>`]]',0,30,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,0),
(31,'document','text/html','p1070 ditto date','p1070-ditto-date',1,0,0,'[[Ditto? &parents=`2` &extenders=`dateFilter` &dateSource=`createdon` &dateFilterSource=`dq` &display=`all` &orderBy=`menuindex ASC` &tpl=`@CODE:<li>[+pagetitle+]</li>`]]',0,31,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,0),
(32,'document','text/html','p1070 ditto json','p1070-ditto-json',1,0,0,'[[Ditto? &parents=`2` &format=`json` &display=`1` &orderBy=`menuindex ASC`]]',0,32,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,0),
(33,'document','text/html','p1070 weblogin','p1070-weblogin',1,0,0,'[[WebLogin?]]',0,33,1,0,1,1700000000,1,1700000000,0,0,0,1700000000,0,0);
-- ファイル管理（管理モード）のルートを content/files にする（ファイルピッカーの files と同じ場所で操作の違いだけを見る）
REPLACE INTO modx_system_settings (setting_name,setting_value) VALUES ('filemanager_path','/var/www/html/content/files/');
-- editor のパスワードを bcrypt（cost 12）にする。setup-site.js が入れる MD5 のままだと、ログインのたびに（ランダムな salt で）ハッシュが書き換わり、DB の控えが毎回違ってしまう。パスワードは Passw0rd!2026
UPDATE modx_manager_users SET password='$2y$12$IuBw3PxBkDOHC598jL5eqeVzIzg9n1owFT.a2WihBv5.B1pEbImcq' WHERE username='editor';
