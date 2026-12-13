<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 文章表「同步外站发布」标记（sync_website）schema
// | 本地无数据库，线上结构变更靠本类幂等重放：
// |   \app\cms\library\ArticleSchema::ensure($pdo, 'yzn_');
// | 同时登记后台表单字段（yzn_model_field），/cms/cms/add|edit 才渲染该字段
// +----------------------------------------------------------------------
namespace app\cms\library;

class ArticleSchema
{
    /** 公众号平台标识：公众号图文管理以「是否含该标识」做去重 */
    const PLATFORM_GZH = 'gzh';

    /** 平台标识 => 名称，与 yzn_model_field.setting.options 同源 */
    protected static $platforms = [
        'gzh'   => '公众号',
        'csdn'  => 'CSDN',
        'zhihu' => '知乎',
        'bjh'   => '百家号',
        'wbtt'  => '微博头条',
        'xhs'   => '小红书',
    ];

    /**
     * 平台标识与名称映射
     * @return array
     */
    public static function platformLabels()
    {
        return self::$platforms;
    }

    /**
     * sync_website 字段定义
     * @return string
     */
    public static function columnDefinition()
    {
        return "varchar(64) NOT NULL DEFAULT '' COMMENT '已发布外站平台(逗号分隔)'";
    }

    /**
     * 表单字段扩展配置（serialize 后写入 yzn_model_field.setting）
     * @return string
     */
    public static function fieldSetting()
    {
        $options = [];
        foreach (self::$platforms as $key => $label) {
            $options[] = $key . ':' . $label;
        }
        return serialize([
            'define'  => self::columnDefinition(),
            'options' => implode("\r\n", $options),
            'value'   => '',
        ]);
    }

    /**
     * 执行 additive schema；可重复运行，返回本次变更项
     * @param  \PDO   $db
     * @param  string $prefix  表前缀
     * @param  int    $modelid 文章模型ID，0=按 tablename=article 自动查找
     * @return array
     */
    public static function ensure($db, $prefix = '', $modelid = 0)
    {
        if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('invalid table prefix');
        }
        $changes = [];

        $table   = $prefix . 'article';
        $columns = self::columnMap($db, $table);
        if (!isset($columns['sync_website'])) {
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `sync_website` " . self::columnDefinition() . " AFTER `flag`");
            $changes[] = 'column:' . $table . '.sync_website';
        }

        if (!$modelid) {
            $stmt = $db->query("SELECT id FROM `{$prefix}model` WHERE tablename = 'article' ORDER BY id ASC LIMIT 1");
            $row  = $stmt->fetch(\PDO::FETCH_ASSOC);
            $modelid = $row ? (int) $row['id'] : 0;
        }
        if ($modelid > 0 && !self::fieldExists($db, $prefix . 'model_field', $modelid)) {
            $now  = time();
            $stmt = $db->prepare("INSERT INTO `{$prefix}model_field` "
                . "(modelid,name,title,remark,pattern,errortips,type,setting,ifsystem,iscore,iffixed,ifrequire,ifsearch,isadd,create_time,update_time,listorder,status) "
                . "VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $modelid,
                'sync_website',
                '同步外站发布',
                '勾选已发布到的平台；公众号创建草稿以「公众号(gzh)」去重',
                '',
                '',
                'checkbox',
                self::fieldSetting(),
                1, // ifsystem：主表字段
                0, // iscore：非内部字段，表单可见
                0,
                0,
                0,
                1, // isadd：新增页可见
                $now,
                $now,
                97,
                1,
            ]);
            $changes[] = 'field:' . $prefix . 'model_field.sync_website';
        }

        return $changes;
    }

    /**
     * 字段值是否已包含指定平台
     * @param  string $value    逗号分隔的平台标识串
     * @param  string $platform
     * @return bool
     */
    public static function hasPlatform($value, $platform)
    {
        $list = array_filter(array_map('trim', explode(',', (string) $value)));
        return in_array($platform, $list, true);
    }

    private static function columnMap($db, $table)
    {
        $map  = [];
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}`");
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $map[$row['Field']] = $row;
        }
        return $map;
    }

    private static function fieldExists($db, $table, $modelid)
    {
        $stmt = $db->prepare("SELECT id FROM `{$table}` WHERE modelid = ? AND name = 'sync_website' LIMIT 1");
        $stmt->execute([$modelid]);
        return (bool) $stmt->fetch(\PDO::FETCH_ASSOC);
    }
}
