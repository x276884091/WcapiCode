<?php
/**
 * +----------------------------------------------------------------------
 * | WcapiCode 独立安装程序
 * +----------------------------------------------------------------------
 * | 自包含安装器：不依赖框架模块/路由，直接用 PDO 建表 + 导入脱敏种子 + 创建超级管理员。
 * | 安装完成后请务必删除本文件（public/install.php）。
 * +----------------------------------------------------------------------
 */

// 关闭输出缓冲、放宽时间与内存限制（导入 SQL 可能耗时）
@set_time_limit(0);
@ini_set('memory_limit', '512M');
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
header('Content-Type: text/html; charset=utf-8');

define('ROOT_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
define('APP_PATH', ROOT_PATH . 'application' . DIRECTORY_SEPARATOR);
define('CONFIG_PATH', ROOT_PATH . 'config' . DIRECTORY_SEPARATOR);
define('DATA_PATH', APP_PATH . 'install' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR);
define('LOCK_FILE', CONFIG_PATH . 'install.lock');

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$base   = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$adminUrl = $scheme . '://' . $host . $base . '/index.php/admin/index/index';

$installed = file_exists(LOCK_FILE);

// 环境检查
$envChecks = [];
$envChecks[] = ['PHP 版本 ≥ 7.4（当前 ' . PHP_VERSION . '）', version_compare(PHP_VERSION, '7.4.0', '>=')];
foreach (['pdo_mysql','mbstring','curl','gd','fileinfo','zip','openssl'] as $ext) {
    $envChecks[] = ['扩展 ' . $ext, extension_loaded($ext)];
}
foreach (['config' => CONFIG_PATH, 'runtime' => ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR, 'public/uploads' => ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR] as $label => $dir) {
    $envChecks[] = ['目录可写 ' . $label, is_dir($dir) && is_writable($dir)];
}
$envOk = !in_array(false, array_column($envChecks, 1), true);

/** 稳健的 SQL 语句分割：尊重单双引号、反引号、\\ 转义、-- # 行注释、/* *\/ 块注释（/*! 保留执行） */
function split_sql_statements($sql)
{
    $stmts   = [];
    $buf     = '';
    $len     = strlen($sql);
    $inSq    = false; // 单引号
    $inDq    = false; // 双引号
    $inBt    = false; // 反引号
    $inLineC = false; // -- 或 # 行注释
    $inBlkC  = false; // /* */ 块注释（ /*! 例外）
    $keepBlk = false; // 当前块注释是否需要保留执行

    for ($i = 0; $i < $len; $i++) {
        $c  = $sql[$i];
        $c2 = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($inLineC) {
            if ($c === "\n") { $inLineC = false; $buf .= $c; }
            continue;
        }
        if ($inBlkC) {
            if ($c === '*' && $c2 === '/') { $inBlkC = false; $i++; if ($keepBlk) { $buf .= '*/'; } continue; }
            if ($keepBlk) { $buf .= $c; }
            continue;
        }
        if (!$inSq && !$inDq && !$inBt) {
            if ($c === '-' && $c2 === '-') { $inLineC = true; $i++; continue; }
            if ($c === '#') { $inLineC = true; continue; }
            if ($c === '/' && $c2 === '*') {
                $inBlkC  = true; $i++;
                $keepBlk = (isset($sql[$i + 1]) && $sql[$i + 1] === '!');
                if ($keepBlk) { $buf .= '/*!'; $i++; }
                continue;
            }
            if ($c === ';') {
                $trim = trim($buf);
                if ($trim !== '') { $stmts[] = $trim; }
                $buf = '';
                continue;
            }
        }

        // 处理引号内的转义（反斜杠）
        if (($inSq || $inDq) && $c === '\\') {
            $buf .= $c . $c2; $i++; continue;
        }
        if ($c === "'" && !$inDq && !$inBt) {
            if ($inSq && $c2 === "'") { $buf .= "''"; $i++; continue; }
            $inSq = !$inSq;
        } elseif ($c === '"' && !$inSq && !$inBt) {
            $inDq = !$inDq;
        } elseif ($c === '`' && !$inSq && !$inDq) {
            $inBt = !$inBt;
        }
        $buf .= $c;
    }
    $trim = trim($buf);
    if ($trim !== '') { $stmts[] = $trim; }
    return $stmts;
}

/** 逐条执行 SQL 文件 */
function run_sql_file(PDO $pdo, $file)
{
    if (!is_file($file)) { throw new Exception('SQL 文件不存在：' . basename($file)); }
    $sql   = file_get_contents($file);
    $stmts = split_sql_statements($sql);
    $n     = 0;
    foreach ($stmts as $stmt) {
        if ($stmt === '') { continue; }
        $pdo->exec($stmt);
        $n++;
    }
    return $n;
}

function random_alnum($len = 6)
{
    $s = '';
    $pool = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $max = strlen($pool) - 1;
    for ($i = 0; $i < $len; $i++) { $s .= $pool[random_int(0, $max)]; }
    return $s;
}

$error = '';
$okMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$installed) {
    $dbHost  = trim(post('db_host'));
    $dbPort  = trim(post('db_port')) ?: '3306';
    $dbName  = trim(post('db_name'));
    $dbUser  = trim(post('db_user'));
    $dbPass  = post('db_pass');
    $prefix  = 'yzn_'; // 固定前缀（种子与代码硬编码依赖）
    $adUser  = 'admin'; // 后台超管账号固定为 admin，不允许修改（用户要求）；密码由安装者自设
    $adPass  = post('ad_pass');
    $adPass2 = post('ad_pass2');
    $adNick  = trim(post('ad_nick')) ?: $adUser;
    $adEmail = trim(post('ad_email'));
    $upHost = trim(post('up_host')) ?: 'https://www.phpwc.cn';
    $upKey  = trim(post('up_appkey'));

    if (!$envOk) {
        $error = '环境检查未通过，请先修复上述红色项。';
    } elseif ($dbName === '' || $dbUser === '' || $adPass === '') {
        $error = '数据库名、数据库用户名、管理员密码均为必填。';
    } elseif (strlen($adPass) < 6) {
        $error = '管理员密码至少 6 位。';
    } elseif ($adPass !== $adPass2) {
        $error = '两次输入的管理员密码不一致。';
    } else {
        try {
            $dsn = "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            // 确保数据库存在
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
            $pdo->exec("USE `{$dbName}`");

            // 写入 config/database.php
            $dbConf = build_database_config($dbHost, $dbPort, $dbName, $dbUser, $dbPass, $prefix);
            if (@file_put_contents(CONFIG_PATH . 'database.php', $dbConf) === false) {
                throw new Exception('无法写入 config/database.php，请检查 config 目录写权限。');
            }

            // 导入结构 + 种子
            $schemaCnt = run_sql_file($pdo, DATA_PATH . 'install_schema.sql');
            $seedCnt   = run_sql_file($pdo, DATA_PATH . 'install_seed.sql');

            // 创建超级管理员（id=1）
            $salt     = random_alnum(6);
            $password = md5(trim($adPass) . $salt);
            $exist = $pdo->query("SELECT id FROM `{$prefix}admin` WHERE id=1")->fetch();
            if ($exist) {
                $stmt = $pdo->prepare("UPDATE `{$prefix}admin` SET username=?, password=?, encrypt=?, nickname=?, email=?, roleid=1, status=1 WHERE id=1");
                $stmt->execute([$adUser, $password, $salt, $adNick, $adEmail]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO `{$prefix}admin` (id, username, password, encrypt, nickname, email, roleid, status, last_login_time, token, safe_region, last_login_region) VALUES (1, ?, ?, ?, ?, ?, 1, 1, ?, '', '', '')");
                $stmt->execute([$adUser, $password, $salt, $adNick, $adEmail, time()]);
            }

            // 生成随机 data_auth_key 写入 config/app.php（替换占位符）
            $authKey = random_alnum(32);
            $appFile = CONFIG_PATH . 'app.php';
            if (is_file($appFile)) {
                $appSrc = file_get_contents($appFile);
                if (strpos($appSrc, 'CHANGE_ME_set_in_env') !== false) {
                    $appSrc = str_replace('CHANGE_ME_set_in_env', $authKey, $appSrc);
                    @file_put_contents($appFile, $appSrc);
                }
            }

            // 生成随机会员Token加密key写入 config/token.php（替换占位符）
            $tokenFile = CONFIG_PATH . 'token.php';
            if (is_file($tokenFile)) {
                $tokenSrc = file_get_contents($tokenFile);
                if (strpos($tokenSrc, 'CHANGE_ME_token_key') !== false) {
                    $tokenSrc = str_replace('CHANGE_ME_token_key', random_alnum(32), $tokenSrc);
                    @file_put_contents($tokenFile, $tokenSrc);
                }
            }

            // 导入运行时基础数据（默认会员组 + 网关设置骨架）
            $defaultsFile = DATA_PATH . 'install_runtime_defaults.php';
            if (!is_file($defaultsFile)) {
                throw new Exception('缺少 install_runtime_defaults.php，安装包不完整。');
            }
            $defaults = require $defaultsFile;
            foreach ($defaults['member_group'] as $row) {
                insert_row($pdo, $prefix . 'member_group', $row);
            }
            foreach ($defaults['getapi_setting'] as $row) {
                if ($row['name'] === 'wcpython_url') { $row['value'] = rtrim($upHost, '/'); }
                if ($row['name'] === 'wcpython_appkey' && $upKey !== '') { $row['value'] = $upKey; }
                insert_row($pdo, $prefix . 'getapi_setting', $row);
            }
            // 缓存配方表（后台「缓存更新」重建与前台缓存自愈依赖）
            if (!empty($defaults['cache'])) {
                foreach ($defaults['cache'] as $row) {
                    insert_row($pdo, $prefix . 'cache', $row);
                }
            }
            // 后台菜单树（默认从源站导出；缺省则后台侧栏空白）
            if (!empty($defaults['menu'])) {
                foreach ($defaults['menu'] as $row) {
                    insert_row($pdo, $prefix . 'menu', $row);
                }
            }

            // 默认会员两户（用户要求）：id=1 admin/123456、id=2 ceshi001/ceshi001，point=100
            // 密码方案与会员登录校验一致：md5(trim(密码).encrypt)；groupid=2 默认会员组、status=1 正常
            // 初始密码为公开默认值，安装完成后请提醒站长尽快修改
            foreach ([1 => ['admin', '123456'], 2 => ['ceshi001', 'ceshi001']] as $mid => $mu) {
                $mExist = $pdo->query("SELECT id FROM `{$prefix}member` WHERE id={$mid}")->fetch();
                if ($mExist) {
                    continue; // 重装/已有会员不覆盖
                }
                $mSalt = random_alnum(6);
                $stmt = $pdo->prepare("INSERT INTO `{$prefix}member` (id, username, nickname, password, encrypt, groupid, status, point, reg_time, email) VALUES (?,?,?,?,?,2,1,100,?,'')");
                $stmt->execute([$mid, $mu[0], $mu[0], md5(trim($mu[1]) . $mSalt), $mSalt, time()]);
            }

            // 站点域名（web_site_xtym/web_site_apiym）保持为空，由管理员安装后在后台自行配置；
            // 未配置时 DomainRoute 行为不做任何域名跳转

            // 生成 config/env.php（本地文件，已 gitignore）
            if (!is_file(CONFIG_PATH . 'env.php')) {
                $envConf = "<?php\nreturn [\n    'env' => 'prod',\n    'log_dir' => 'version_log',\n    'release_secret' => '" . bin2hex(random_bytes(32)) . "',\n    'release_token_ttl' => 86400,\n    'release_pull_whitelist' => [],\n    'update_source' => '',\n];\n";
                @file_put_contents(CONFIG_PATH . 'env.php', $envConf);
            }

            // 写锁
            @file_put_contents(LOCK_FILE, 'installed at ' . date('Y-m-d H:i:s') . "\n");

            $okMsg = "安装成功！共执行结构语句 {$schemaCnt} 条、数据语句 {$seedCnt} 条。";
        } catch (Exception $e) {
            $error = '安装失败：' . $e->getMessage();
        }
    }
}

function insert_row($pdo, $table, $row)
{
    $cs = array_keys($row);
    $sql = "INSERT INTO `$table` (`" . implode('`,`', $cs) . "`) VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($row));
}

function post($k)
{
    return isset($_POST[$k]) ? $_POST[$k] : '';
}

function build_database_config($host, $port, $name, $user, $pass, $prefix)
{
    $varExport = var_export(['hostname' => $host, 'database' => $name, 'username' => $user, 'password' => $pass], true);
    $host_ = $host; $port_ = $port; $name_ = $name; $user_ = $user; $pass_ = addslashes($pass); $prefix_ = $prefix;
    $php = "<?php\n// 由安装程序自动生成 on " . date('Y-m-d H:i:s') . "\nreturn [\n    'type'            => 'mysql',\n    'hostname'        => '{$host_}',\n    'database'        => '{$name_}',\n    'username'        => '{$user_}',\n    'password'        => '{$pass_}',\n    'hostport'        => '{$port_}',\n    'dsn'             => '',\n    'params'          => [],\n    'charset'         => 'utf8mb4',\n    'prefix'          => '{$prefix_}',\n    'debug'           => env('database.debug', false),\n    'deploy'          => 0,\n    'rw_separate'     => false,\n    'master_num'      => 1,\n    'slave_no'        => '',\n    'fields_strict'   => false,\n    'resultset_type'  => 'array',\n    'auto_timestamp'  => false,\n    'datetime_format' => 'Y-m-d H:i:s',\n    'sql_explain'     => false,\n    'query'           => '\\\\think\\\\db\\\\Query',\n];\n";
    return $php;
}
?>
<!DOCTYPE html>
<html lang="zh-cn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>WcapiCode 安装向导</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Microsoft YaHei",Arial,sans-serif;background:#f4f6f9;color:#333;line-height:1.6}
.wrap{max-width:720px;margin:40px auto;padding:0 16px}
.card{background:#fff;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:32px}
h1{font-size:22px;margin-bottom:6px;color:#1e9fff}
.sub{color:#888;font-size:13px;margin-bottom:24px}
.grp{margin-bottom:26px}
.grp h2{font-size:15px;border-left:4px solid #1e9fff;padding-left:10px;margin-bottom:14px;color:#333}
.row{display:flex;flex-wrap:wrap;margin:0 -8px 12px}
.field{flex:1;min-width:260px;padding:0 8px}
label{display:block;font-size:13px;margin-bottom:5px;color:#555}
input{width:100%;padding:9px 12px;border:1px solid #dcdfe6;border-radius:6px;font-size:14px}
input:focus{border-color:#1e9fff;outline:none}
.hint{font-size:12px;color:#999;margin-top:4px}
.btn{display:inline-block;width:100%;padding:12px;background:#1e9fff;color:#fff;border:none;border-radius:6px;font-size:15px;cursor:pointer;margin-top:8px}
.btn:hover{background:#0d8ae6}
.msg{padding:12px 16px;border-radius:6px;margin-bottom:20px;font-size:14px}
.err{background:#fef0f0;color:#e64242;border:1px solid #fde2e2}
.ok{background:#f0f9eb;color:#52a344;border:1px solid #e1f3d8}
.locked{background:#fdf6ec;color:#e6a23c;border:1px solid #faecd8}
a{color:#1e9fff;text-decoration:none}
.footer{text-align:center;color:#aaa;font-size:12px;margin-top:20px}
code{background:#f5f5f5;padding:2px 6px;border-radius:4px;font-size:13px}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <h1>WcapiCode · 安装向导</h1>
    <div class="sub">开源聚合 API 售卖平台 · ThinkPHP 5.1 · 在线安装</div>

    <?php if ($installed): ?>
      <div class="msg locked"><b>系统已安装。</b> 如需重新安装，请先删除服务器上的 <code>config/install.lock</code> 文件。<br>
      后台地址：<a href="<?= htmlspecialchars($adminUrl) ?>"><?= htmlspecialchars($adminUrl) ?></a></div>
      <div class="msg err">出于安全考虑，请尽快删除 <code>public/install.php</code> 安装文件。</div>
    <?php else: ?>

      <div class="grp">
        <h2>⓪ 环境检查</h2>
        <?php foreach ($envChecks as $c): ?>
          <div class="hint" style="color:<?= $c[1] ? '#52a344' : '#e64242' ?>"><?= $c[1] ? '✓' : '✗' ?> <?= htmlspecialchars($c[0]) ?></div>
        <?php endforeach; ?>
      </div>

      <?php if ($error): ?><div class="msg err"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
      <?php if ($okMsg): ?>
        <div class="msg ok"><?php echo htmlspecialchars($okMsg); ?><br>
        后台地址：<a href="<?= htmlspecialchars($adminUrl) ?>"><?= htmlspecialchars($adminUrl) ?></a><br>
        管理员账号：<b><?php echo htmlspecialchars($adUser ?? ''); ?></b>（固定，不可修改）<br>
        默认会员：<b>admin / 123456</b>、<b>ceshi001 / ceshi001</b>（point=100），登录后请尽快修改密码。<br>
        <b>请立即删除 <code>public/install.php</code>，并牢记你的管理员密码。</b></div>
      <?php else: ?>

      <form method="post" autocomplete="off">
        <div class="grp">
          <h2>① 数据库配置</h2>
          <div class="hint" style="margin-bottom:10px">请先在宝塔面板创建好数据库与数据库用户，安装程序会向其中导入全部表结构与初始数据。</div>
          <div class="row">
            <div class="field"><label>数据库服务器</label><input name="db_host" value="127.0.0.1"></div>
            <div class="field"><label>端口</label><input name="db_port" value="3306"></div>
          </div>
          <div class="row">
            <div class="field"><label>数据库名 *</label><input name="db_name" placeholder="如 wcapicode"></div>
            <div class="field"><label>数据库用户名 *</label><input name="db_user" placeholder="如 wcapicode"></div>
          </div>
          <div class="row">
            <div class="field"><label>数据库密码</label><input type="text" name="db_pass" autocomplete="new-password"></div>
            <div class="field"><label>表前缀</label><input value="yzn_" disabled><div class="hint">固定为 yzn_，不可修改</div></div>
          </div>
        </div>

        <div class="grp">
          <h2>② 超级管理员</h2>
          <div class="row">
            <div class="field"><label>管理员账号</label><input name="ad_user" value="admin" readonly style="background:#f2f2f2;color:#888;" title="固定为 admin，不允许修改"></div>
            <div class="field"><label>昵称</label><input name="ad_nick" placeholder="默认与账号相同"></div>
          </div>
          <div class="row">
            <div class="field"><label>管理员密码 *（≥6位）</label><input type="password" name="ad_pass" autocomplete="new-password"></div>
            <div class="field"><label>确认密码 *</label><input type="password" name="ad_pass2" autocomplete="new-password"></div>
          </div>
          <div class="row">
            <div class="field"><label>邮箱（选填）</label><input name="ad_email"></div>
          </div>
        </div>

        <div class="grp">
          <h2>③ 上游对接（可选，可跳过）</h2>
          <div class="hint" style="margin-bottom:10px">对接网程聚合数据（www.phpwc.cn）：注册并购买 AppKey 后填入，即可在后台「接口同步」拉取产品目录并对外售卖接口。鉴权方式为 Authorization: Bearer AppKey，无需 PID。也可安装完成后在后台「API平台设置」中填写。</div>
          <div class="row">
            <div class="field"><label>上游接口域名</label><input name="up_host" value="https://www.phpwc.cn"></div>
            <div class="field"><label>AppKey（选填）</label><input type="text" name="up_appkey" autocomplete="new-password" placeholder="网程聚合数据用户中心-API设置获取"></div>
          </div>
        </div>

        <button type="submit" class="btn"<?= $envOk ? '' : ' disabled' ?>>开始安装</button>
      </form>

      <?php endif; ?>
    <?php endif; ?>

    <div class="footer">WcapiCode 安装向导 · PHP <?php echo phpversion(); ?> · MySQL</div>
  </div>
</div>
</body>
</html>
