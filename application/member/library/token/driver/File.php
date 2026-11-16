<?php
// +----------------------------------------------------------------------
// | WcapiCode [ 开源聚合API售卖平台 ]
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------

namespace app\member\library\token\driver;

use app\member\library\token\Driver;

/**
 * 文件Token驱动（默认驱动，无需 Redis，开箱即用）
 * 存储结构：runtime/token/<加密token>.php 单token文件 + user_<id>.json 会员token索引
 * 单机部署适用；多机/高并发场景请在 config/token.php 切换 redis 驱动
 */
class File extends Driver
{
    protected $options = [
        'path'       => '',
        'expire'     => 0,
        'userprefix' => 'user_',
    ];

    public function __construct($options = [])
    {
        if (!empty($options)) {
            $this->options = array_merge($this->options, $options);
        }
        if (empty($this->options['path'])) {
            // ThinkPHP 5.1 未定义 RUNTIME_PATH 常量，须通过 App 容器取运行时路径
            $this->options['path'] = \think\facade\App::getRuntimePath() . 'token' . DIRECTORY_SEPARATOR;
        }
        if (!is_dir($this->options['path'])) {
            mkdir($this->options['path'], 0755, true);
        }
    }

    /**
     * 存储Token
     * @param string $token   Token标识
     * @param int    $user_id 会员ID
     * @param int    $expire  过期时长,0表示无限,单位秒
     * @return bool
     */
    public function set($token, $user_id, $expire = 0)
    {
        if (is_null($expire)) {
            $expire = $this->options['expire'];
        }
        if ($expire instanceof \DateTime) {
            $expire = $expire->getTimestamp() - time();
        }
        $expiretime = $expire ? time() + $expire : 0;
        $key  = $this->getEncryptedToken($token);
        $data = ['user_id' => (int) $user_id, 'expiretime' => $expiretime];
        $ok   = $this->writeJson($this->tokenFile($key), $data);

        // 维护会员token索引（供 clear 使用）
        $indexFile = $this->indexFile($user_id);
        $index     = $this->readJson($indexFile);
        if (!in_array($key, $index, true)) {
            $index[] = $key;
            $this->writeJson($indexFile, $index);
        }
        return $ok;
    }

    /**
     * 获取Token内的信息
     * @param string $token Token标识
     * @return array
     */
    public function get($token)
    {
        $key  = $this->getEncryptedToken($token);
        $data = $this->readJson($this->tokenFile($key));
        if (!$data || !isset($data['user_id'])) {
            return [];
        }
        if (!empty($data['expiretime']) && $data['expiretime'] < time()) {
            $this->delete($token); // 惰性清理过期token
            return [];
        }
        $expires_in = !empty($data['expiretime']) ? $data['expiretime'] - time() : 365 * 86400;
        return [
            'token'      => $token,
            'user_id'    => $data['user_id'],
            'expiretime' => !empty($data['expiretime']) ? $data['expiretime'] : time() + $expires_in,
            'expires_in' => $expires_in,
        ];
    }

    /**
     * 判断Token是否可用
     * @param string $token   Token标识
     * @param int    $user_id 会员ID
     * @return bool
     */
    public function check($token, $user_id)
    {
        $data = $this->get($token);
        return $data && $data['user_id'] == $user_id;
    }

    /**
     * 删除Token
     * @param string $token Token标识
     * @return bool
     */
    public function delete($token)
    {
        $key  = $this->getEncryptedToken($token);
        $data = $this->readJson($this->tokenFile($key));
        @unlink($this->tokenFile($key));
        if ($data && isset($data['user_id'])) {
            $indexFile = $this->indexFile($data['user_id']);
            $index     = $this->readJson($indexFile);
            $index     = array_values(array_diff($index, [$key]));
            $this->writeJson($indexFile, $index);
        }
        return true;
    }

    /**
     * 删除指定用户的所有Token
     * @param int $user_id 会员ID
     * @return bool
     */
    public function clear($user_id)
    {
        $indexFile = $this->indexFile($user_id);
        $index     = $this->readJson($indexFile);
        foreach ($index as $key) {
            @unlink($this->tokenFile($key));
        }
        @unlink($indexFile);
        return true;
    }

    protected function tokenFile($key)
    {
        return $this->options['path'] . $key . '.php';
    }

    protected function indexFile($user_id)
    {
        return $this->options['path'] . $this->options['userprefix'] . (int) $user_id . '.json';
    }

    protected function readJson($file)
    {
        if (!is_file($file)) {
            return [];
        }
        $raw = @file_get_contents($file);
        // 首行 <?php exit; 防直接访问（.php 后缀被 Web 服务器执行而非下载）
        $raw = preg_replace('/^<\?php exit;[^\n]*\n/', '', (string) $raw);
        $arr = json_decode($raw, true);
        return is_array($arr) ? $arr : [];
    }

    protected function writeJson($file, $data)
    {
        $content = "<?php exit; // 本文件为系统Token存储，请勿访问或修改\n" . json_encode($data, JSON_UNESCAPED_UNICODE);
        return file_put_contents($file, $content, LOCK_EX) !== false;
    }
}