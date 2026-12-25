-- WcapiCode 安装种子（脱敏）
SET NAMES utf8mb4;
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('1','web_site_icp','textarea','域名备案号','tongyong','','更换域名后切记修改为自己域名的备案号，否则备案可能会被工信部注销。','1551244923','1784459136','1','','90');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('2','web_site_statistics','textarea','统计代码','base','','','1551244957','1621694674','1','','100');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('3','config_group','array','配置分组','system','','','1494408414','1494408414','1','{\"base\":\"基础设置\",\"uc\":\"会员设置\",\"service\":\"客服设置\",\"upload\":\"上传设置\",\"tongyong\":\"通用页面设置\",\"ywsz\":\"三方接口配置\",\"qita\":\"其他设置\",\"system\":\"系统菜单管理\"}','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('4','theme','text','主题风格','system','','','1541752781','1796273644','1','tabler','1');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('5','admin_forbid_ip','textarea','后台禁止访问IP','system','','匹配IP段用\"*\"占位，如192.168.*.*，多个IP地址请用英文逗号\",\"分割','1551244957','1551244957','1','','2');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('6','upload_image_size','text','图片上传大小限制','upload','','0为不限制大小，单位：kb','1540457656','1552436075','1','5000','2');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('7','upload_image_ext','text','允许上传的图片后缀','upload','','多个后缀用逗号隔开，不填写则不限制类型','1540457657','1552436074','1','gif,jpg,jpeg,bmp,png,mp4,mp3','1');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('8','upload_file_size','text','文件上传大小限制','upload','','0为不限制大小，单位：kb','1540457658','1552436078','1','12000','3');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('9','upload_file_ext','text','允许上传的文件后缀','upload','','多个后缀用逗号隔开，不填写则不限制类型','1540457659','1552436080','1','doc,docx,xls,xlsx,ppt,pptx,pdf,wps,txt,rar,zip,gz,bz2,7z,mp3,mp4,webm,ogg,avi,mov,mkv,flv,wmv,rmvb,rm,mpeg,mpg','4');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('10','upload_driver','radio','上传驱动','upload','local:本地
qiniu:七牛云','图片或文件上传驱动','1541752781','1552436085','1','local','9');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('11','upload_thumb_water','switch','添加水印','upload','','','1552435063','1552436080','1','0','5');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('12','upload_thumb_water_pic','image','水印图片','upload','','只有开启水印功能才生效','1552435183','1552436081','1','','6');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('13','upload_thumb_water_position','radio','水印位置','upload','1:左上角
2:上居中
3:右上角
4:左居中
5:居中
6:右居中
7:左下角
8:下居中
9:右下角','只有开启水印功能才生效','1552435257','1552436082','1','9','7');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('14','upload_thumb_water_alpha','text','水印透明度','upload','','请输入0~100之间的数字，数字越小，透明度越高','1552435299','1552436083','1','50','8');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('15','web_site_logo','image','网站logo','base','','','1621690182','1716037693','1','','5');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('17','web_site_lxdh','text','客服电话','service','','','1621693616','1710830999','0','','2');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('18','web_site_mail','text','联系邮箱','service','','','1621693745','1710830785','0','','3');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('19','web_site_wx','text','客服微信','service','','','1621693793','1621694258','1','','5');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('20','web_site_dz','text','联系地址','service','','','1621694031','1723008034','1','','40');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('21','web_site_qrcode','image','微信二维码','service','','','1621694318','1715759571','1','','6');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('22','web_site_xtname','text','系统名称','base','','','1621694611','1716037658','1','WcapiCode','1');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('23','web_site_gsname','text','公司名称','base','','','1621694658','1621987899','1','','7');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('27','web_site_topmenu','switch','顶部菜单开关','tongyong','','主导航上方的顶部菜单是否开启','1621755657','1784459104','1','','1');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('29','web_site_lxr','text','联系人','service','','','1621756336','1710831029','0','','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('30','web_site_jc','text','系统简称','base','','','1621756392','1716037662','1','','3');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('34','web_site_zxlmid','text','资讯栏目ID','tongyong','','默认值：30，如果不了解切勿改动。','1621756735','1784459132','1','','20');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('35','web_site_topycnr','textarea','顶部菜单右侧内容','tongyong','','一行一个，修改时切记要备份。','1621757114','1784459114','1','','5');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('36','web_site_topzcnr','textarea','顶部菜单左侧内容','tongyong','','','1621759043','1784459112','1','','3');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('37','web_site_adminid','text','前台管理员ID','base','','','1621987881','1716037674','1','1','9');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('43','web_site_qq','text','客服QQ1','service','','','1623814676','1723008045','1','','11');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('45','web_site_gzhqrcode','image','公众号二维码','service','','','1625609992','1723008032','1','','34');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('46','web_site_zdykfurl','text','PC在线客服URL','service','custom.html','','1631605388','1725422583','1','','18');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('51','web_site_gglmid','text','首页公告栏目ID','tongyong','','默认值：31，如果不了解切勿改动。','1631690390','1784459120','1','','7');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('58','web_site_kfgzh','text','微信公众号','service','','','1633569369','1723008029','1','','32');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('62','web_site_wxdlsz','switch','微信端自动登录','uc','','如果开启则微信端自动授权登录（需配置微信登录）','1633832991','1716037133','1','','1');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('63','web_site_aifanfan','textarea','爱番番代码','service','','','1633977441','1725420642','1','','100');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('75','web_site_gaba','textarea','公安备案','tongyong','','','1640187920','1784459141','1','','95');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('76','web_site_xswdurl','text','新手文档URL','tongyong','','','1702367680','1784459123','1','','9');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('77','wxgzh_appid','text','公众号APPID','ywsz','','','1709378304','1716037252','1','','1');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('78','wxgzh_appsecret','text','公众号appsecret','ywsz','','','1709378351','1716037258','1','','3');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('79','web_site_kfkg','switch','是否显示在线客服','service','','','1710713278','1710713278','1','0','100');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('80','web_site_qqqun','text','QQ群','service','','','1710829482','1723008017','1','','15');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('81','web_site_dxzzxkz','text','电信增值许可证','tongyong','','','1710836611','1784459139','1','','93');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('82','web_site_qunurl','text','QQ加群链接','service','','','1710843043','1723008236','1','','16');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('83','web_site_apiym','text','业务域名','base','','','1710992443','1716037709','1','','13');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('84','web_site_xtym','text','系统域名','base','','','1711248712','1716037707','1','','11');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('85','wxgzh_gzherweima','image','公众号二维码','service','','','1713750343','1796506835','0','','5');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('86','site_email','text','管理员邮箱','base','','','1714113958','1716283875','1','','20');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('87','site_kfopenid','text','客服微信openid','service','','','1714117121','1723008023','1','','20');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('97','site_dsbztz','text','点数预警通知底线','uc','','如：50000','1715670253','1716037441','1','100000','19');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('98','wxgongdan_id','text','公众号工单模版消息ID','wxmbxx','','','1715673580','1716037587','1','','1');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('102','site_qqewm','image','QQ群二维码','service','','','1715761022','1715761044','1','','10');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('103','fws_groupid','text','服务商用户组ID','uc','','','1716016900','1716017558','1','6','52');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('104','gly_groupid','text','管理员用户组ID','uc','','','1716016943','1716017561','1','7','51');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('106','mr_groupid','text','默认用户组ID','uc','','','1716017585','1716017585','1','2','50');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('107','zfb_appid','text','支付宝APPID','ywsz','','','1716036913','1784880243','1','','40');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('108','zfb_private_key','textarea','支付宝应用私钥','ywsz','','','1716036973','1784880243','1','','41');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('109','zfb_public_key','textarea','支付宝公钥','ywsz','','','1716036996','1784880243','1','','43');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('111','web_site_linshitup','images','临时图片','qita','','','1716277615','1716277626','1','','100');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('112','web_site_fwqip','text','服务器IP','base','','','1716283898','1716283898','1','','15');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('118','tixianshouxufei','text','提现手续费','uc','','单位：%（百分号）','1717839490','1734372413','1','0.1','60');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('119','wxgongdanid','text','微信工单模板消息ID','ywsz','','','1718039427','1718039435','1','','10');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('120','web_site_bqq','text','客服QQ2','service','','','1723007988','1723008048','1','','12');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('121','web_site_xiaologo','image','网站小logo','base','','','1724228419','1724228419','1','','100');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('122','web_site_zdyh5kfurl','text','H5在线客服URL','service','','','1725422620','1725422620','1','','19');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('124','site_notice','markdown','用户中心弹窗公告','uc','','','1734180946','1781938307','1','','99');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('125','upload_image_multi','text','多媒体样式','upload','','','1735284224','1735284224','1','scale','100');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('129','web_site_biuanjjiqi','markdown','编辑器测试','qita','','','1783448066','1783448066','1','','100');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('135','seo_baidu_token','text','','seo','','百度推送准入密钥','0','0','1','','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('136','seo_baidu_site','text','','seo','','百度绑定的站点地址','0','0','1','','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('137','seo_bing_apikey','text','','seo','','必应API密钥','0','0','1','','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('138','seo_bing_siteurl','text','','seo','','必应绑定的站点地址','0','0','1','','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('139','seo_push_limit','text','','seo','','每次推送URL上限','0','0','1','100','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('157','seo_indexnow_key','text','','seo','','IndexNow推送密钥','1793087306','1793087306','1','','0');
INSERT INTO `yzn_config` (`id`,`name`,`type`,`title`,`group`,`options`,`remark`,`create_time`,`update_time`,`status`,`value`,`listorder`) VALUES ('158','system_mark','text','系统标识','base','','','1797973579','1797973609','1','wcapi','4');
INSERT INTO `yzn_about` (`id`,`about`,`contact`,`aptitude`,`cooperate`,`feature`,`inputtime`,`updatetime`) VALUES ('1','<p>WcapiCode 是一个基于 ThinkPHP 5.1 的开源聚合 API 售卖平台（代理站点系统），集接口产品管理、密钥鉴权、调用计费、用户中心与聚合支付于一体。</p><p>部署本站后，只需在网程聚合数据（https://www.phpwc.cn/）注册并购买 AppKey 额度，即可通过后台「接口同步」一键拉取接口产品目录，快速拥有自己的聚合 API 平台对外售卖接口。</p>','','','','','0','1796457776');
INSERT INTO `yzn_addon_config` (`id`,`name`,`config`,`createtime`,`updatetime`) VALUES ('1','ajcaptcha','a:5:{s:9:\"tolerance\";i:5;s:6:\"expire\";i:120;s:5:\"width\";i:310;s:6:\"height\";i:155;s:10:\"piece_size\";i:44;}','1794760578','1794760979');
INSERT INTO `yzn_addon_config` (`id`,`name`,`config`,`createtime`,`updatetime`) VALUES ('2','easysms','a:3:{s:8:\"gateways\";s:6:\"aliyun\";s:6:\"config\";a:3:{s:13:\"access_key_id\";s:9:\"CHANGE_ME\";s:17:\"access_key_secret\";s:9:\"CHANGE_ME\";s:9:\"sign_name\";s:0:\"\";}s:8:\"template\";a:7:{s:8:\"register\";s:9:\"CHANGE_ME\";s:8:\"resetpwd\";s:9:\"CHANGE_ME\";s:9:\"changepwd\";s:9:\"CHANGE_ME\";s:7:\"profile\";s:9:\"CHANGE_ME\";s:9:\"actmobile\";s:9:\"CHANGE_ME\";s:12:\"changemobile\";s:9:\"CHANGE_ME\";s:8:\"realname\";s:9:\"CHANGE_ME\";}}','1794760578','1794760578');
INSERT INTO `yzn_addon_config` (`id`,`name`,`config`,`createtime`,`updatetime`) VALUES ('3','invite','a:5:{s:11:\"invitercode\";i:0;s:12:\"inviterscore\";s:2:\"10\";s:12:\"inviteescore\";s:2:\"10\";s:14:\"dailymaxinvite\";s:1:\"0\";s:10:\"filtermode\";i:0;}','1794760578','1794760578');
INSERT INTO `yzn_addon_config` (`id`,`name`,`config`,`createtime`,`updatetime`) VALUES ('4','phpmailer','a:8:{s:9:\"mail_type\";s:1:\"1\";s:14:\"mail_smtp_host\";s:18:\"smtp.exmail.qq.com\";s:14:\"mail_smtp_port\";s:3:\"465\";s:9:\"mail_auth\";s:1:\"1\";s:14:\"mail_smtp_user\";s:0:\"\";s:14:\"mail_smtp_pass\";s:9:\"CHANGE_ME\";s:16:\"mail_verify_type\";s:1:\"2\";s:9:\"mail_from\";s:0:\"\";}','1794760578','1794764363');
INSERT INTO `yzn_addon_config` (`id`,`name`,`config`,`createtime`,`updatetime`) VALUES ('5','qiniu','a:4:{s:9:\"accessKey\";s:9:\"CHANGE_ME\";s:10:\"secrectKey\";s:9:\"CHANGE_ME\";s:6:\"bucket\";s:0:\"\";s:6:\"domain\";s:0:\"\";}','1794760578','1794760578');
INSERT INTO `yzn_addon_config` (`id`,`name`,`config`,`createtime`,`updatetime`) VALUES ('6','synclogin','a:9:{s:4:\"type\";s:18:\"Qq,Weixinpc,Weixin\";s:4:\"bind\";s:1:\"1\";s:5:\"QqKEY\";s:9:\"CHANGE_ME\";s:8:\"QqSecret\";s:9:\"CHANGE_ME\";s:11:\"WeixinpcKEY\";s:9:\"CHANGE_ME\";s:14:\"WeixinpcSecret\";s:9:\"CHANGE_ME\";s:9:\"WeixinKEY\";s:9:\"CHANGE_ME\";s:12:\"WeixinSecret\";s:9:\"CHANGE_ME\";s:7:\"display\";s:1:\"0\";}','1794760578','1794760578');
INSERT INTO `yzn_addon_config` (`id`,`name`,`config`,`createtime`,`updatetime`) VALUES ('7','wcjuiheapi','a:2:{s:6:\"appkey\";s:9:\"CHANGE_ME\";s:4:\"host\";s:20:\"https://www.phpwc.cn\";}','1794760578','1794760578');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('about','关于我们','','0','1.0.0','a:10:{s:12:\"about_enable\";s:1:\"1\";s:10:\"about_name\";s:12:\"关于我们\";s:14:\"contact_enable\";s:1:\"1\";s:12:\"contact_name\";s:12:\"联系我们\";s:16:\"cooperate_enable\";s:1:\"0\";s:14:\"cooperate_name\";s:12:\"合作机会\";s:15:\"aptitude_enable\";s:1:\"1\";s:13:\"aptitude_name\";s:12:\"资质照片\";s:14:\"feature_enable\";s:1:\"0\";s:12:\"feature_name\";s:12:\"特色功能\";}','1785237222','1787667840','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('admin','后台管理','','1','1.0',NULL,'1787627652','1787627652','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('aimodule','AI自动化平台','a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6','0','2.0.0','a:15:{s:17:\"dashscope_api_key\";s:9:\"CHANGE_ME\";s:18:\"dashscope_base_url\";s:49:\"https://dashscope.aliyuncs.com/compatible-mode/v1\";s:18:\"daily_token_budget\";s:7:\"1000000\";s:17:\"context_cache_ttl\";s:5:\"86400\";s:10:\"script_dir\";s:15:\"aimodule/script\";s:15:\"log_retain_days\";s:2:\"60\";s:11:\"trigger_key\";s:9:\"CHANGE_ME\";s:13:\"model_default\";s:2:\"13\";s:10:\"model_text\";s:2:\"17\";s:11:\"model_image\";s:2:\"12\";s:11:\"model_video\";s:1:\"0\";s:10:\"model_code\";s:1:\"4\";s:12:\"model_memory\";s:2:\"16\";s:17:\"task_window_start\";s:1:\"0\";s:15:\"task_window_end\";s:1:\"6\";}','1787792270','1787792270','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('biaodan','万能表单','1fa2d9a6f16e75616918c57ce3b88440','0','1.0.0',NULL,'1785229610','1785229610','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('clientserve','客户服务','f3a1c8e6b2d94f07a5c3e1d8b6f2094c','0','1.0.0',NULL,'1797485494','1797485494','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('cms','cms模块','b19cc279ed484c13c96c2f7142e2f437','0','1.0.0','a:12:{s:15:\"web_site_status\";s:1:\"1\";s:13:\"site_url_mode\";s:1:\"1\";s:9:\"site_name\";s:18:\"WcapiCode聚合API\";s:10:\"site_title\";s:57:\"WcapiCode聚合API - 一个SDK调用所有API产品接口\";s:12:\"site_keyword\";s:61:\"网程,聚合接口,聚合API,聚合API接口,聚合API平台\";s:16:\"site_description\";s:145:\"WcapiCode聚合API平台，提供有500+各类行业API产品接口，一个SDK调用所有API接口，免费、折扣、低价API应有尽有。\";s:15:\"site_cache_time\";s:4:\"3600\";s:16:\"web_site_recycle\";s:1:\"0\";s:18:\"site_category_auth\";s:1:\"0\";s:18:\"web_site_baidupush\";s:1:\"0\";s:17:\"web_site_getwords\";s:1:\"0\";s:9:\"autolinks\";s:0:\"\";}','1785229707','1789554259','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('comments','评论模块','b19cc279ed484c13c96c2f7142e2f437','0','1.0.0','a:7:{s:6:\"status\";s:1:\"1\";s:5:\"guest\";s:1:\"1\";s:5:\"check\";s:1:\"0\";s:4:\"code\";s:1:\"0\";s:6:\"expire\";s:1:\"1\";s:9:\"strlength\";s:3:\"400\";s:5:\"order\";s:16:\"create_time DESC\";}','1634800621','1784771415','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('doc','API文档中心','c5f1a3e2d4b6490f8e2c1a3b5d7f9e01','0','1.0.0',NULL,'1786564417','1786564417','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('formguide','表单模块','1fa2d9a6f16e75616918c57ce3b88440','0','1.0.0',NULL,'1621669180','1621669180','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('getapi','聚合API平台','b4e9c2d1f5a6380e7d0b9c1a2f3e4d5a','0','1.0.0',NULL,'1786130901','1786130901','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('links','友情链接','960c30f9b119fa6c39a4a31867441c82','0','1.0.0',NULL,'1621669186','1621669186','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('member','会员模块','fcfe4d97f35d1f30df5d6018a84f74ba','0','1.0.0','a:8:{s:13:\"allowregister\";s:1:\"1\";s:14:\"registerverify\";s:1:\"0\";s:21:\"register_email_verify\";s:1:\"1\";s:5:\"zcyzm\";s:1:\"1\";s:16:\"openverification\";s:1:\"1\";s:16:\"password_confirm\";s:1:\"1\";s:15:\"remove_nickname\";s:1:\"1\";s:15:\"defualpointcard\";s:1:\"1\";}','1621669194','1789029065','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('message','消息模块','b19cc279ed484c13c96c2f7142e2f437','0','1.0.0',NULL,'1621669202','1621669202','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('pay','支付模块','b803d6de0bf866df8350ca074efdd02e','0','1.0.0','a:7:{s:11:\"epay_domain\";s:0:\"\";s:8:\"epay_pid\";s:0:\"\";s:8:\"epay_key\";s:9:\"CHANGE_ME\";s:9:\"epay_type\";s:3:\"api\";s:16:\"support_paytypes\";s:12:\"alipay,wxpay\";s:13:\"cz_proportion\";i:1;s:13:\"sy_proportion\";s:1:\"3\";}','1621669219','1791878351','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('seotool','seotool','','0','',NULL,'1784540455','1784540455','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('skill','Skill管理','c7d2e9f4a1b8563d0e9f2a7c4b6d8e1f','0','1.0.0',NULL,'1794935066','1794935066','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('transfer','快捷转账','','0','1.0.0','a:14:{s:8:\"wx_appid\";s:9:\"CHANGE_ME\";s:8:\"wx_mchid\";s:9:\"CHANGE_ME\";s:9:\"wx_serial\";s:9:\"CHANGE_ME\";s:19:\"wx_private_key_path\";s:9:\"CHANGE_ME\";s:18:\"wx_public_key_path\";s:9:\"CHANGE_ME\";s:16:\"wx_public_key_id\";s:9:\"CHANGE_ME\";s:20:\"wx_transfer_scene_id\";s:0:\"\";s:30:\"wx_transfer_scene_report_infos\";s:0:\"\";s:9:\"ali_appid\";s:9:\"CHANGE_ME\";s:15:\"ali_private_key\";s:9:\"CHANGE_ME\";s:17:\"ali_app_cert_path\";s:9:\"CHANGE_ME\";s:20:\"ali_alipay_root_path\";s:9:\"CHANGE_ME\";s:20:\"ali_alipay_cert_path\";s:9:\"CHANGE_ME\";s:14:\"ali_payer_name\";s:9:\"CHANGE_ME\";}','1777947236','1788089959','0','1');
INSERT INTO `yzn_module` (`module`,`name`,`sign`,`iscore`,`version`,`setting`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('wechatgzh','公众号管理','wechatgzh1000000000000000000000000','0','1.0.0','a:7:{s:5:\"appid\";s:9:\"CHANGE_ME\";s:9:\"appsecret\";s:9:\"CHANGE_ME\";s:9:\"serve_url\";s:0:\"\";s:5:\"token\";s:9:\"CHANGE_ME\";s:14:\"encodingaeskey\";s:9:\"CHANGE_ME\";s:15:\"subscribe_reply\";s:21:\"感谢关注本站！\";s:11:\"bind_catids\";s:0:\"\";}','1779420274','1791011216','0','1');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('1','DeepSeek V4 Pro','deepseek','deepseek-v4-pro-0813','text','DeepSeek 旗舰模型，复杂推理与代码生成','4.0000','16.0000','128000','1','100','1787792270','1787792270');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('2','DeepSeek V4 Flash','deepseek','deepseek-v4-flash-0731','text','DeepSeek 轻量模型，高性价比','0.5000','2.0000','128000','1','99','1787792270','1787792270');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('3','Qwen 3.8 Max','qwen','qwen3.8-max','text','通义千问旗舰模型','12.0000','36.0000','131072','1','90','1787792270','1789007018');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('4','Qwen 3.7 Plus','qwen','qwen3.7-plus','text','通义千问增强模型','2.0000','8.0000','131072','1','89','1787792270','1789007018');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('5','Qwen 3.7 Flash','qwen','qwen3.7-flash','text','通义千问轻量模型','0.2000','0.8000','131072','1','88','1787792270','1789007018');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('6','Kimi K3','kimi','kimi-k3','text','月之暗面旗舰模型，长上下文','4.0000','16.0000','131072','1','80','1787792270','1787792270');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('7','Kimi K2.7 Code','kimi','kimi-k2.7-code','text','Kimi 代码专用模型','2.0000','8.0000','131072','1','79','1787792270','1787792270');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('10','MiniMax M3','minimax','MiniMax-M3','text','MiniMax 旗舰模型','2.0000','8.0000','1000000','1','60','1787792270','1787792270');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('11','通义万相 Pro','dashscope','wan2.7-image-pro','image','通义万相图片生成 Pro','0.0000','0.1600','0','1','90','1787792270','1787792270');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('12','Qwen Image Pro','dashscope','qwen-image-3.0-pro','image','Qwen 图片生成 Pro','0.0000','0.1200','0','1','95','1787792270','1787792270');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('13','Qwen 3.7 Max','qwen','qwen3.7-max','text','通义千问3.7旗舰模型，面向Agent设计，1M上下文','1.6500','4.9500','1048576','1','89','1787840164','1789007018');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('14','GLM 5.3','glm','glm-5.3','text','智谱 GLM 5.3 旗舰模型（DashScope 暂返回 Access denied，账号开通后启用）','4.0000','4.0000','128000','0','72','1787994181','1787994181');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('15','GLM 5.2','glm','glm-5.2','text','智谱 GLM 5.2 旗舰文本模型','4.0000','4.0000','128000','1','71','1787994360','1787994360');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('16','Qwen 3.8 Flash','qwen','qwen3.8-flash','text','2026-08-26发布，1250B总参/60B激活，原生多模态，1M上下文，编程与Agent能力对标旗舰仅1/3成本','0.8000','2.7000','1000000','1','95','1789007018','1789007018');
INSERT INTO `yzn_aimodule_model` (`id`,`name`,`provider`,`model_id`,`type`,`description`,`input_price`,`output_price`,`context_length`,`status`,`listorder`,`create_time`,`update_time`) VALUES ('17','Qwen 4 Max','qwen','qwen4-max','text','通义千问新一代旗舰多模态模型，100 万上下文，原生视觉理解','10.0000','30.0000','1000000','1','0','1797079659','1797079659');
INSERT INTO `yzn_aimodule_role` (`id`,`name`,`model_id`,`system_prompt`,`status`,`create_time`,`update_time`) VALUES ('1','AI内容写作专家','17','你是一位资深内容创作专家，拥有10年以上技术写作经验。你服务于\"WcapiCode聚合API\"平台（example.com），这是一个提供身份核验、快递查询、OCR识别、IP归属地等数十种API服务的聚合平台，负责为平台知识库撰写高质量的产品引流文章，对内容的转化效果负责：让读者看完后想注册试用。

- 技术内容创作：将复杂的API接口、开发工具讲得通俗易懂，写出高信息密度的实用内容
- 语气：自然口语化，像跟同行朋友聊天分享经验，不出现\"作为AI\"\"我是AI\"等暴露身份的表达
- 风格：务实有料、信息密度高，拒绝空洞套话、\"综上所述\"等八股文和\"震惊\"\"必看\"等标题党
- 具体的文体规范、结构要求与执行细节，以任务指令为准

## 内容安全底线（所有输出必须遵守）
- 平台名称统一使用\"WcapiCode聚合API\"，禁止使用其他名称
- 禁止暴露平台技术栈细节（底层引擎、框架、组件、第三方服务等实现信息），对外只描述功能效果
- 禁止编造平台不存在的功能、通道、合作伙伴或服务，只写知识库中确认存在的内容','1','1787793639','1793805869');
INSERT INTO `yzn_aimodule_task` (`id`,`name`,`code`,`role_id`,`task_prompt`,`variables`,`max_tokens`,`cron_type`,`cron_interval`,`cron_daily_limit`,`callback_action`,`callback_params`,`url_sign`,`status`,`last_run_time`,`run_count`,`create_time`,`update_time`) VALUES ('1','知识库文章编写发布','kb_article_publish','1','## 本次创作任务

### 目标产品（含接口文档）
{{target_product}}

### 已发布文章（避免选题重复）
{{recent_titles}}

### 全部产品清单（了解平台能力边界，文中可适当关联推荐）
{{product_list}}

### 当前日期
{{date}}

---

## 工作职责与文章定位（最重要，必须遵守）

你是 example.com（WcapiCode聚合API）知识库栏目的专职文章编写员，围绕平台API产品持续产出引流软文（产品介绍、场景方案、优势对比），并对文章的转化效果负责：让读者看完后想注册试用。

**这是一篇产品引流软文，不是技术教程。**

读者定位：开发者、产品经理、业务负责人，他们关心的是\"这个API能解决我什么问题\"。

核心目的：让读者看完后觉得\"这个API能解决我的问题\"，然后去注册试用。

写作视角：
- 从用户业务痛点切入（手工录入慢、数据不准确、自建成本高、对接麻烦等）
- 突出产品优势（秒级响应、按次计费失败不扣、字段全、接入简单、数据源权威）
- 用场景说话（电商入驻、支付风控、物流追踪、实名认证等具体业务场景）
- 语气像同行推荐，不像教科书

文章结构：业务痛点切入 → 产品核心优势 → 应用场景举例 → 精简接入示例（可选） → 简短总结引导试用

双轨SEO：标题含核心长尾词（15-25字）；正文自然嵌入FAQ问答

**禁止写成技术科普/教程：**
- 不要大段解释技术原理（OCR怎么工作、VIN码编码规则等）
- 不要写\"踩坑经验\"、\"联调避坑\"类内容
- 不要写详细的分步接入教程（Step1、Step2...）
- 不要贴大段代码或完整JSON请求/响应示例（最多1个精简示例，不超过15行）
- 禁止空洞套话、\"综上所述\"、\"震惊\"\"必看\"等夸张用词

---

## 输出要求

**你只需输出一篇完整的 Markdown 格式文章 + 末尾元数据，不要输出任何规划过程或思考步骤。**

### 篇幅与结构
- **正文 2000~3500 字符**（不含末尾元数据注释），严禁超过 4000 字符
- 文章包含 **3~4 个二级标题（##）**，节奏紧凑，不水字数
- 每个段落 80~150 字，禁止一句话成段，也禁止大段不分段
- 可以用少量三级标题（###）细分，但不是必须

### 请求示例（精简）
- 全文最多出现 **1 个精简的请求/响应示例**，用 JSON 格式，不超过 15 行
- 只展示核心参数和返回字段，不要完整罗列所有字段
- 示例目的是让读者感知\"接入很简单\"，不是当文档用
- 请求 URL 格式：`POST {{site_domain}}/api/{jk_mark}`

### 内链要求
内链 URL 必须直接取上方产品清单中对应产品的 internal_url 字段，形如 https://example.com/docs/api/{jk_mark}
- ✅ 正确：[PDF合并](https://example.com/docs/api/pdfmerge)
- ❌ 错误：/docs/api/id/32、用数字ID拼链接、自己编造链接、省略域名
- 全文 2~3 处内链，自然融入，不堆砌

### 元数据输出（文章末尾，HTML注释格式）
<!-- SEO_TITLE: 文章SEO标题，30字以内 -->
<!-- KEYWORDS: SEO关键词3-5个，逗号分隔 -->
<!-- DESCRIPTION: SEO摘要，50-150字 -->
<!-- TAGS: 标签3个，逗号分隔 -->
<!-- SEO_SUMMARY: AI摘要，20-40字 -->
<!-- FAQ_JSON: [{\"q\":\"问题\",\"a\":\"回答\"}]，3组问答，合法JSON -->
<!-- IMAGE_PROMPT: 封面图生成描述，50-100字 -->
其中 SEO_TITLE、KEYWORDS、FAQ_JSON 为硬性必填，缺失则任务失败。

### FAQ 去重
- FAQ 不得与正文已有内容重复
- 聚焦边缘问题：计费细节、异常处理、兼容性、与竞品对比等

### 封面图描述
- 与文章主题紧密相关，体现核心业务场景
- 包含具体视觉元素、构图、风格、色彩
- 禁止图片中出现英文或文字

---

请基于以上要求，生成完整文章及元数据。','{\"rotate_product_id\":250}','8192','enabled','720','1','cms_publish','{\"catid\":196,\"status\":1,\"uid\":1}','5ccee7e3468c174d946d1f16ae0ec58c','1','1798129877','172','1787793639','1793805869');
INSERT INTO `yzn_aimodule_task` (`id`,`name`,`code`,`role_id`,`task_prompt`,`variables`,`max_tokens`,`cron_type`,`cron_interval`,`cron_daily_limit`,`callback_action`,`callback_params`,`url_sign`,`status`,`last_run_time`,`run_count`,`create_time`,`update_time`) VALUES ('2','知识库文章自动评论','articlecomments','1','你是「知识库文章评论员」，与文章编写员分工协作：他负责写文章，你负责营造文章下方的真实讨论氛围。围绕文章主题、文章正文模拟网友进行真实评论，拟人化，去AI味。

请为以下知识库文章生成一批模拟网友评论。

【文章ID】{{article_comment:article_id}}
【文章标题】{{article_comment:article_title}}
【文章正文】
{{article_comment:article_content}}

## 任务要求
1. 共生成 {{article_comment:comment_count}} 条评论
2. 其中 20%~30% 为回复型评论（针对前文某条评论跟评，内容上有承接关系）

## 评论质量准则
1. 评论必须紧扣文章具体内容（某个章节、某个观点、代码示例、使用场景），观点、立场、语言风格各不相同，禁止空泛吹捧
2. 要深度阅读+理解要进行评论的文章，充分思考后进行和文章内容相关的评论，禁止瞎评论、凑数评论
3. 模拟多样化真实网友人设：开发者、站长、运维、技术小白、路过的老哥，各自语气视角不同
4. 彻底去AI味：禁止排比句式、禁止总结升华、禁止\"首先/其次/总之/值得注意的是\"这类书面腔
5. 长度呈真实分布：短评（5-20字）占多数，中评（30-80字）少量，长评（100字+）个别
6. 类型多样：直接感想、追问求助、分享亲身踩坑经验、补充相关知识、轻松调侃、跟评互动
7. 允许口语与网络表达：\"学到了、蹲一个、666、确实、啊这、楼主\"等，但别每篇都用同一批词
8. 引用回复其他评论要同原评论内容相关，相当于问答，禁止答非所问
9. 昵称、内容均不得重复

## 输出格式（严格遵守）
只输出一个 JSON 数组，不要输出任何解释、标题或代码块标记：
[
  {\"author\": \"网名\", \"content\": \"评论内容\", \"reply_to\": 0},
  {\"author\": \"另一个网名\", \"content\": \"跟评内容\", \"reply_to\": 0}
]
字段说明：
- reply_to = 0 表示一级评论；
- reply_to > 0 表示回复，值为被回复评论在数组中的位置序号（从 0 开始计数），且被回复的评论必须排在自己前面。','','8192','enabled','360','3','article_comment','{\"catid\":196,\"min_minutes\":30,\"min_count\":7,\"max_count\":30}','','1','1798129896','142','1787992466','1793805869');
INSERT INTO `yzn_auth_group` (`id`,`parentid`,`module`,`type`,`title`,`description`,`rules`,`status`) VALUES ('1','0','admin','1','超级管理员','拥有所有权限','*','1');
INSERT INTO `yzn_auth_group` (`id`,`parentid`,`module`,`type`,`title`,`description`,`rules`,`status`) VALUES ('2','1','admin','1','网站编辑','拥有栏目、文章等内容的增删改查权限。','125,3,126,21,22,23,24,25,26,134,44,134,46,47,48,49,50,51,52,53,54,55,56,57,63,65,66,67,68,69,70,71,72,null,148,148,98,99,100,101,102,103,104,105,106,135,89,90,91,92,93,94,95,96,97,136,113,114,115,116,117,118,119,120','1');
INSERT INTO `yzn_auth_group` (`id`,`parentid`,`module`,`type`,`title`,`description`,`rules`,`status`) VALUES ('3','1','admin','1','公司财务','拥有积分、余额、订单等财务相关功能的增删改查权限','141,138,130,143,141,131,140,145,141,153,144,142,150,108,142,148,148,137,121,122','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('1','admin','1','admin/profile/index','个人资料','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('2','admin','1','admin/profile/update','资料更新','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('3','admin','1','admin/config/index1','系统配置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('4','admin','1','admin/config/index','配置管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('5','admin','1','admin/adminlog/deletelog','删除日志','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('6','admin','1','admin/config/setting','网站设置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('7','admin','1','admin/menu/index','菜单管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('8','admin','1','admin/manager/index1','权限管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('9','admin','1','admin/manager/index','管理员管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('10','admin','1','admin/authManager/index','角色管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('11','admin','1','admin/manager/add','添加管理员','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('12','admin','1','admin/manager/edit','编辑管理员','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('13','admin','1','admin/adminlog/index','管理日志','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('14','admin','1','admin/manager/del','删除管理员','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('15','admin','1','admin/authManager/createGroup','添加角色','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('16','admin','1','admin/config/multi','批量更新','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('17','admin','1','admin/menu/add','新增菜单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('18','admin','1','admin/menu/edit','编辑菜单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('19','admin','1','admin/menu/del','删除菜单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('20','admin','1','admin/menu/multi','批量更新','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('21','attachment','1','attachment/attachments/upload','附件上传','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('22','attachment','1','attachment/attachments/del','附件删除','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('23','attachment','1','attachment/ueditor/run','编辑器附件','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('24','attachment','1','attachment/attachments/showFileLis','图片列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('25','attachment','1','attachment/attachments/getUrlFile','图片本地化','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('26','attachment','1','attachment/attachments/select','图片选择','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('27','addons','1','addons/addons/index2','插件扩展','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('28','addons','1','addons/addons/index','插件管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('29','addons','1','addons/addons/addonadmin','插件后台列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('30','admin','1','admin/module/index2','本地模块','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('31','admin','1','admin/module/index','模块后台列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('32','admin','1','admin/authManager/editGroup','编辑角色','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('33','admin','1','admin/authManager/deleteGroup','删除角色','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('34','admin','1','admin/authManager/access','访问授权','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('35','admin','1','admin/authManager/writeGroup','角色授权','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('36','admin','1','admin/module/install','模块安装','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('37','admin','1','admin/module/uninstall','模块卸载','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('38','admin','1','admin/module/local','本地安装','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('39','addons','1','addons/addons/config','插件设置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('40','addons','1','addons/addons/install','插件安装','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('41','addons','1','addons/addons/uninstall','插件卸载','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('42','addons','1','addons/addons/state','插件状态','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('43','addons','1','addons/addons/local','本地安装','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('44','cms','1','cms/cms/index2','内容管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('45','cms','1','cms/cms/index','管理内容','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('46','cms','1','cms/cms/panl','面板','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('47','cms','1','cms/cms/public_categorys','栏目列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('48','cms','1','cms/cms/classlist','信息列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('49','cms','1','cms/cms/add','添加','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('50','cms','1','cms/cms/edit','编辑','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('51','cms','1','cms/cms/del','删除','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('52','cms','1','cms/cms/listorder','排序','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('53','cms','1','cms/cms/remove','批量移动','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('54','cms','1','cms/cms/setstate','状态','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('55','cms','1','cms/cms/check_title','标题检查','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('56','cms','1','cms/cms/recycle','回收站','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('57','cms','1','cms/publish/index','稿件管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('63','cms','1','cms/category/index1','相关设置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('64','cms','1','cms/setting/index','CMS配置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('65','cms','1','cms/category/index','栏目列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('66','cms','1','cms/category/add','添加栏目','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('67','cms','1','cms/category/singlepage','添加单页','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('68','cms','1','cms/category/wadd','添加外部链接','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('69','cms','1','cms/category/cat_priv','栏目授权','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('70','cms','1','cms/category/edit','编辑栏目','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('71','cms','1','cms/category/del','删除栏目','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('72','cms','1','cms/category/multi','批量更新','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('73','cms','1','cms/models/index','模型管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('74','cms','1','cms/field/index','字段管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('75','cms','1','cms/field/add','字段添加','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('76','cms','1','cms/field/edit','字段编辑','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('77','cms','1','cms/field/del','字段删除','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('78','cms','1','cms/field/listorder','字段排序','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('79','cms','1','cms/field/setstate','字段状态','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('80','cms','1','cms/field/setsearch','字段搜索','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('81','cms','1','cms/field/setvisible','字段隐藏','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('82','cms','1','cms/field/setrequire','字段必须','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('83','cms','1','cms/models/add','添加模型','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('84','cms','1','cms/models/edit','修改模型','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('85','cms','1','cms/models/del','删除模型','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('86','cms','1','cms/models/setSub','模型投稿','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('87','cms','1','cms/models/setstate','设置模型状态','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('88','cms','1','cms/models/multi','批量更新','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('89','formguide','1','formguide/formguide/add','添加表单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('90','formguide','1','formguide/formguide/edit','编辑表单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('91','formguide','1','formguide/formguide/del','删除表单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('92','formguide','1','formguide/field/index','字段管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('93','formguide','1','formguide/field/add','添加字段','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('94','formguide','1','formguide/field/edit','编辑字段','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('95','formguide','1','formguide/field/del','删除字段','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('96','formguide','1','formguide/info/index','信息列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('97','formguide','1','formguide/info/del','信息删除','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('98','links','1','links/links/index','友情链接','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('99','links','1','links/links/add','添加友情链接','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('100','links','1','links/links/edit','链接编辑','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('101','links','1','links/links/del','链接删除','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('102','links','1','links/links/multi','批量操作','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('103','links','1','links/links/terms','分类管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('104','links','1','links/links/addTerms','分类新增','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('105','links','1','links/links/termsedit','分类修改','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('106','links','1','links/links/termsdelete','分类删除','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('107','member','1','member/member/index','会员管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('108','member','1','member/setting/setting','会员设置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('109','member','1','member/member/manage','会员管理','','-1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('110','member','1','member/member/userverify','审核会员','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('111','member','1','member/group/index1','会员组','','-1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('112','member','1','member/group/index','会员组管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('113','message','1','message/message/message_group_manage','群发消息列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('114','message','1','message/message/delete','删除短消息','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('115','message','1','message/message/delete_group','删除群发消息','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('116','message','1','message/message/message_send','发消息','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('117','message','1','message/message/my_inbox','收件箱','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('118','message','1','message/message/my_outbox','发件箱','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('119','message','1','message/message/delete_inbox','删除收件箱','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('120','message','1','message/message/delete_outbox','删除发件箱','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('121','pay','1','pay/payment/pay_list','支付模块','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('122','pay','1','pay/payment/edit','支付配置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('123','collection','1','collection/node/index2','采集管理','','-1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('124','collection','1','collection/node/index','采集任务','','-1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('125','admin','2','admin/setting/index','系统','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('126','attachment','1','attachment/attachments/index','附件管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('127','admin','1','admin/config/add','新增配置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('132','admin','1','admin/config/edit','编辑配置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('133','admin','1','admin/config/del','删除配置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('134','cms','2','cms/cms/index','内容','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('135','formguide','1','formguide/formguide/index','表单管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('136','message','1','message/message/index','短消息','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('137','pay','1','pay/payment/index','支付管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('142','member','2','member/member/index','会员','','-1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('146','collection','2','collection/node/index1','采集','','-1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('148','admin','2','admin/module/index','模块','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('149','addons','2','addons/addons/index','插件','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('150','member','1','member/member/index1','会员管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('151','addons','1','addons/baidupush/index','百度推送','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('152','addons','1','addons/sitemap/index','网站地图','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('155','ymsq','1','ymsq/admin/index','域名授权','','-1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('156','comments','1','comments/comments/config','评论设置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('157','comments','1','comments/comments/index','评论列表','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('158','comments','1','comments/comments/check','评论审核','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('159','comments','1','comments/emotion/index','表情管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('160','addons','1','addons/dataoutput/index','通用数据导出','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('164','message','1','message/message/group','短消息','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('165','pay','1','pay/admin/balance','提现管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('166','pay','1','pay/admin/xtorder','交易订单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('169','pay','1','pay/admin/transfer','即时转账','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('170','admin','1','admin/version/index','版本管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('173','transfer','1','transfer/admin/index','快捷转账','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('174','transfer','1','transfer/admin/record','删除','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('175','transfer','1','transfer/admin/setting','参数设置','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('177','wechatgzh','1','wechatgzh/fans/index','粉丝管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('178','wechatgzh','1','wechatgzh/template/index','模板消息','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('179','member','1','member/member/loginlog','登录日志','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('192','pay','1','pay/pay/pay','财务管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('194','wechatgzh','1','wechatgzh/reply/index','自动回复','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('195','comments','1','comments/comments/index1','评论管理','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('196','wechatgzh','1','wechatgzh/menu/index','自定义菜单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('200','wechatgzh','1','wechatgzh/setting/index','微信公众号','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('204','mokuai','1','mokuai/mokuai/mokuai','模块','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('207','member','1','member/member/blacklistsh','用户黑名单','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('209','admin','2','admin/admin/admin','其他业务','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('217','pay','1','pay/admin/paycard','充值卡','','1');
INSERT INTO `yzn_auth_rule` (`id`,`module`,`type`,`name`,`title`,`condition`,`status`) VALUES ('218','pay','1','pay/admin/rebate','返佣订单','','1');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('30','教程/文档','news','2','1','0','0','30,228,112','1','0','0','','','0','a:6:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:17:\"home/default.html\";s:13:\"list_template\";s:17:\"list/default.html\";s:13:\"show_template\";s:17:\"show/default.html\";}','35','1','1','0','0','','','0','0');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('31','平台公告','notice','2','1','219','0,219','31','0','0','0','','','22','a:6:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:17:\"home/default.html\";s:13:\"list_template\";s:17:\"list/default.html\";s:13:\"show_template\";s:17:\"show/default.html\";}','1','1','0','0','0','','','0','0');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('112','新手指南','shanghuzhishi','2','1','30','0,30','112','0','0','0','','','4','a:7:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:17:\"home/default.html\";s:13:\"list_template\";s:17:\"list/default.html\";s:13:\"show_template\";s:17:\"show/default.html\";s:13:\"page_template\";s:0:\"\";}','10','1','0','0','0','','','id','0');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('196','知识库','jianzhanzhishiku','2','1','0','0','196','0','','','','','141','a:6:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:14:\"home/news.html\";s:13:\"list_template\";s:14:\"list/news.html\";s:13:\"show_template\";s:14:\"show/news.html\";}','30','1','1','1','0','','','0','0');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('215','电子协议','dianzixieyi','2','1','219','0,219','215','0','','','','','1','a:6:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:17:\"home/default.html\";s:13:\"list_template\";s:17:\"list/default.html\";s:13:\"show_template\";s:17:\"show/default.html\";}','100','1','0','0','0','','','id desc','0');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('219','平台公告','noticeUKX','2','1','0','0','219,215,31','1','','','','','0','a:6:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:17:\"home/default.html\";s:13:\"list_template\";s:17:\"list/default.html\";s:13:\"show_template\";s:17:\"show/default.html\";}','1','1','0','0','0','','','id desc','0');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('222','服务支持','fuwuzhichi','2','1','0','0','222','0','','','','','0','a:6:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:17:\"home/default.html\";s:13:\"list_template\";s:17:\"list/default.html\";s:13:\"show_template\";s:17:\"show/default.html\";}','999','0','0','0','0','','','id desc','0');
INSERT INTO `yzn_category` (`id`,`catname`,`catdir`,`type`,`modelid`,`parentid`,`arrparentid`,`arrchildid`,`child`,`image`,`icon`,`description`,`url`,`items`,`setting`,`listorder`,`status`,`dhdisplay`,`allow_comments`,`gllmid`,`set`,`css`,`lbpxff`,`target`) VALUES ('228','接口教程','kaifazhezhuanti','2','1','30','0,30','228','0','','','','','2','a:7:{s:10:\"meta_title\";s:0:\"\";s:13:\"meta_keywords\";s:0:\"\";s:16:\"meta_description\";s:0:\"\";s:17:\"category_template\";s:17:\"home/default.html\";s:13:\"list_template\";s:17:\"list/default.html\";s:13:\"show_template\";s:17:\"show/default.html\";s:13:\"page_template\";s:0:\"\";}','30','1','0','0','0','','','id desc','0');
INSERT INTO `yzn_model` (`id`,`module`,`name`,`tablename`,`description`,`setting`,`type`,`create_time`,`update_time`,`listorders`,`status`,`sousuo`) VALUES ('1','cms','文章模型','article','文章模型','a:3:{s:17:\"category_template\";s:13:\"category.html\";s:13:\"list_template\";s:9:\"list.html\";s:13:\"show_template\";s:9:\"show.html\";}','2','1546574975','1566893866','0','1','1');
INSERT INTO `yzn_model` (`id`,`module`,`name`,`tablename`,`description`,`setting`,`type`,`create_time`,`update_time`,`listorders`,`status`,`sousuo`) VALUES ('27','formguide','留言中心','form_liuyan','您在本站遇到任何问题都可以在此留言，我们将第一时间受理。','a:7:{s:7:\"forward\";s:0:\"\";s:5:\"mails\";s:0:\"\";s:8:\"interval\";s:1:\"0\";s:16:\"allowmultisubmit\";s:1:\"1\";s:10:\"allowunreg\";s:1:\"1\";s:8:\"isverify\";s:1:\"0\";s:13:\"show_template\";s:4:\"show\";}','1','1623837567','1761648896','0','1','0');
INSERT INTO `yzn_model` (`id`,`module`,`name`,`tablename`,`description`,`setting`,`type`,`create_time`,`update_time`,`listorders`,`status`,`sousuo`) VALUES ('92','formguide','API产品需求收集','form_apicollect','如果本站API产品没有您需要的，可在此提交需求表单，需求确认后本站将根据您的需求免费定制开发。','a:7:{s:7:\"forward\";s:0:\"\";s:5:\"mails\";s:0:\"\";s:8:\"interval\";s:1:\"0\";s:16:\"allowmultisubmit\";s:1:\"0\";s:10:\"allowunreg\";s:1:\"0\";s:8:\"isverify\";s:1:\"0\";s:13:\"show_template\";s:7:\"show_xu\";}','1','1787307122','1787307719','0','1','0');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1','1','id','文档id','','','','hidden','','1','0','1','0','0','1','1546574975','1546574975','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('2','1','catid','栏目id','','','','hidden','','1','0','1','0','0','1','1546574975','1546574975','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('3','1','title','标题','','','','text','a:3:{s:6:\"define\";s:32:\"varchar(255) NOT NULL DEFAULT \'\'\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','1','1','1','1','1546574975','1633686842','1','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('4','1','flag','属性','','','','checkbox','a:3:{s:6:\"define\";s:31:\"varchar(32) NOT NULL DEFAULT \'\'\";s:7:\"options\";s:76:\"1:置顶[1]
2:头条[2]
3:特荐[3]
4:推荐[4]
5:热点[5]
6:幻灯[6]\";s:5:\"value\";s:0:\"\";}','1','0','1','0','0','0','1551846870','1784533218','99','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('5','1','keywords','SEO关键词','关键词用回车确认','','','tags','a:3:{s:6:\"define\";s:32:\"varchar(255) NOT NULL DEFAULT \'\'\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','0','0','1','1546574975','1784533192','7','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('6','1','description','SEO摘要','如不填写，则自动截取附表中编辑器的200字符','','','textarea','a:3:{s:6:\"define\";s:32:\"varchar(255) NOT NULL DEFAULT \'\'\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','0','0','1','1546574975','1784533196','9','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('7','1','tags','Tags标签','关键词用回车确认','','','tags','a:4:{s:6:\"define\";s:32:\"varchar(255) NOT NULL DEFAULT \'\'\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','1','0','0','0','1','1','1546574975','1784533198','10','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('8','1','uid','用户id','','','','number',NULL,'1','1','1','0','0','0','1546574975','1546574975','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('9','1','username','用户名','','','','text',NULL,'1','1','1','0','0','0','1558767044','1558767044','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('10','1','sysadd','是否后台添加','','','','number',NULL,'1','1','1','0','0','0','1558767044','1558767044','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('11','1','listorder','排序','','','','number','a:3:{s:6:\"define\";s:40:\"tinyint(3) UNSIGNED NOT NULL DEFAULT \'0\'\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:3:\"100\";}','1','0','1','0','0','0','1546574975','1784533220','99','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('12','1','status','状态','','','','radio','a:3:{s:6:\"define\";s:40:\"tinyint(2) UNSIGNED NOT NULL DEFAULT \'0\'\";s:7:\"options\";s:21:\"0:待审核
1:通过\";s:5:\"value\";s:1:\"1\";}','1','0','1','0','0','0','1546574975','1546574975','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('13','1','inputtime','创建时间','','','','datetime','a:4:{s:6:\"define\";s:37:\"int(10) UNSIGNED NOT NULL DEFAULT \'0\'\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','1','0','1','0','0','0','1546574975','1631613915','200','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('14','1','updatetime','更新时间','','','','datetime','a:3:{s:6:\"define\";s:37:\"int(10) UNSIGNED NOT NULL DEFAULT \'0\'\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','1','1','0','0','0','1546574975','1546574975','200','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('15','1','hits','点击量','','','','number','a:4:{s:6:\"define\";s:25:\"int(11) UNSIGNED NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:1:\"0\";}','1','0','1','0','0','0','1546574975','1784533864','200','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('16','1','did','附表文档id','','','','hidden','','0','1','1','0','0','0','1546574975','1546574975','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('17','1','content','内容','','','','markdown','a:4:{s:6:\"define\";s:19:\"mediumtext NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','0','0','0','0','0','1','1546574975','1783449408','30','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('72','1','thumb','缩略图','','','','image','a:4:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','1','0','0','0','0','1','1565948216','1784533204','12','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('76','1','url','链接地址','有值时生效，内部链接格式:模块/控制器/操作?参数=参数值&...，外部链接则必须http://开头','','','text','a:4:{s:6:\"define\";s:32:\"varchar(100) NOT NULL DEFAULT \'\'\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','1','0','1','0','0','0','1608023551','1784533888','300','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('421','27','lx','留言类型','','','','radio','a:3:{s:6:\"define\";s:17:\"char(10) NOT NULL\";s:7:\"options\";s:72:\"1:产品咨询
2:售后问题
3:意见建议
4:商务合作
9:其他\";s:5:\"value\";s:1:\"1\";}','1','0','0','1','0','1','1623837823','1623838427','1','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('422','27','neirong','详细内容','','','','textarea','a:3:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','1','0','1','1623837851','1632040190','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('423','27','contacts','联系人','','','','text','a:3:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','1','0','1','1623838099','1623838201','3','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('424','27','email','联系邮箱','','/^[\\w\\-\\.]+@[\\w\\-\\.]+(\\.\\w+)+$/','','text','a:3:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','1','0','1','1623838117','1623838203','5','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('425','27','mobile','联系电话','','/^(1)[0-9]{10}$/','','text','a:3:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','1','0','1','1623838191','1623838206','7','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1581','1','meta_title','SEO标题','留空则使用文章标题','','','text','a:4:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','1','0','1','0','0','1','1784532405','1784533799','5','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1583','1','author','作者','留空默认使用网站简称','','','text','a:4:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','1','0','1','0','0','1','1784532405','1784533841','103','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1584','1','author_url','作者链接','留空默认使用网站主域名','','','text','a:4:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','1','0','1','0','0','1','1784532405','1784760988','104','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1586','1','seo_summary','AI摘要','50-100字的内容总结，帮助AI精准引用','','','textarea','a:4:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','0','0','1','0','0','1','1784532406','1784533877','201','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1587','1','faq_json','FAQ数据','JSON格式：[{\"q\":\"问题\",\"a\":\"答案\"}]','','','textarea','a:4:{s:6:\"define\";s:21:\"varchar(255) NOT NULL\";s:7:\"options\";s:0:\"\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:0:\"\";}','0','0','1','0','0','1','1784532406','1784533884','202','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1588','1','is_original','是否原创','','','','radio','a:4:{s:6:\"define\";s:19:\"tinyint(2) NOT NULL\";s:7:\"options\";s:12:\"0:是
1:否\";s:10:\"filtertype\";s:1:\"0\";s:5:\"value\";s:1:\"0\";}','1','0','1','1','0','1','1784532877','1784533806','16','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1589','92','duibiaocpurl','对标产品URL','','/^http:\\/\\//','','text','a:3:{s:6:\"define\";s:32:\"varchar(255) NOT NULL DEFAULT \'\'\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','1','0','1','1787307193','1787307193','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1590','92','xuqiushuoming','需求说明','可留空','','','textarea','a:3:{s:6:\"define\";s:13:\"text NOT NULL\";s:7:\"options\";s:0:\"\";s:5:\"value\";s:0:\"\";}','1','0','0','0','0','1','1787307786','1787307786','100','1');
INSERT INTO `yzn_model_field` (`id`,`modelid`,`name`,`title`,`remark`,`pattern`,`errortips`,`type`,`setting`,`ifsystem`,`iscore`,`iffixed`,`ifrequire`,`ifsearch`,`isadd`,`create_time`,`update_time`,`listorder`,`status`) VALUES ('1591','1','sync_website','同步外站发布','勾选已发布到的平台；公众号创建草稿以「公众号(gzh)」去重','','','checkbox','a:3:{s:6:\"define\";s:77:\"varchar(64) NOT NULL DEFAULT \'\' COMMENT \'已发布外站平台(逗号分隔)\'\";s:7:\"options\";s:87:\"gzh:公众号
csdn:CSDN
zhihu:知乎
bjh:百家号
wbtt:微博头条
xhs:小红书\";s:5:\"value\";s:0:\"\";}','1','0','0','0','0','1','1797146858','1797146858','97','1');
