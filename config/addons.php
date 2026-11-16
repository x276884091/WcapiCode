<?php

return array (
  'autoload' => false,
  'hooks' => 
  array (
    'action_begin' => 
    array (
      0 => '\\addons\\ajcaptcha\\Ajcaptcha',
    ),
    'admin_login_form' => 
    array (
      0 => '\\addons\\ajcaptcha\\Ajcaptcha',
    ),
    'captcha_render' => 
    array (
      0 => '\\addons\\ajcaptcha\\Ajcaptcha',
    ),
    'sms_send' => 
    array (
      0 => '\\addons\\easysms\\Easysms',
    ),
    'sms_notice' => 
    array (
      0 => '\\addons\\easysms\\Easysms',
    ),
    'sms_check' => 
    array (
      0 => '\\addons\\easysms\\Easysms',
    ),
    'markdown' => 
    array (
      0 => '\\addons\\editormd\\Editormd',
    ),
    'ems_send' => 
    array (
      0 => '\\addons\\phpmailer\\Phpmailer',
    ),
    'ems_notice' => 
    array (
      0 => '\\addons\\phpmailer\\Phpmailer',
    ),
    'ems_check' => 
    array (
      0 => '\\addons\\phpmailer\\Phpmailer',
    ),
    'app_init' => 
    array (
      0 => '\\addons\\phpmailer\\Phpmailer',
      1 => '\\addons\\queue\\Queue',
      2 => '\\app\\cms\\behavior\\Hooks',
    ),
    'upload_after' => 
    array (
      0 => '\\addons\\qiniu\\Qiniu',
    ),
    'upload_delete' => 
    array (
      0 => '\\addons\\qiniu\\Qiniu',
    ),
    'sync_login' => 
    array (
      0 => '\\addons\\synclogin\\Synclogin',
    ),
    'user_config' => 
    array (
      0 => '\\addons\\synclogin\\Synclogin',
    ),
    'user_sidenav_after' => 
    array (
      0 => '\\app\\biaodan\\behavior\\Hooks',
      1 => '\\app\\cms\\behavior\\Hooks',
      2 => '\\app\\message\\behavior\\Hooks',
      3 => '\\app\\pay\\behavior\\Hooks',
    ),
    'content_delete_end' => 
    array (
      0 => '\\app\\comments\\behavior\\Hooks',
      1 => '\\app\\member\\behavior\\Hooks',
    ),
    'content_edit_end' => 
    array (
      0 => '\\app\\member\\behavior\\Hooks',
    ),
  ),
  'route' => 
  array (
  ),
);