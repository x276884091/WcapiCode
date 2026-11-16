<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号模板消息管理（含一键同步）
// +----------------------------------------------------------------------
namespace app\wechatgzh\controller;

use app\common\controller\Adminbase;
use app\wechatgzh\library\WeChatFactory;
use app\wechatgzh\model\Template as Template_Model;

class Template extends Adminbase
{
    /**
     * @var Template_Model
     */
    protected $modelClass;

    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new Template_Model;
    }

    /**
     * 模板列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $page  = $this->request->param('page/d', 1);
            $limit = $this->request->param('limit/d', 20);
            $count = $this->modelClass->count();
            $list  = $this->modelClass->order('id', 'desc')->page($page, $limit)->select();
            return json(['code' => 0, 'msg' => '', 'count' => $count, 'data' => $list]);
        }
        return $this->fetch();
    }

    /**
     * 公众号当前行业（cgi-bin/template/get_industry）
     * 说明：行业是公众号全局属性，不在单个模板里返回；
     * get_all_private_template 的 primary_industry / deputy_industry 字段微信现在总是返回空。
     */
    public function industry()
    {
        if (!WeChatFactory::isReady()) {
            return json(['code' => 1, 'msg' => '参数未配置']);
        }
        try {
            $app  = WeChatFactory::app();
            $resp = $app->template_message->getIndustry();
            $primary = isset($resp['primary_industry']) ? $resp['primary_industry'] : [];
            $second  = isset($resp['secondary_industry']) ? $resp['secondary_industry'] : [];
            $fmt = function ($arr) {
                $a = isset($arr['first_class']) ? $arr['first_class'] : '';
                $b = isset($arr['second_class']) ? $arr['second_class'] : '';
                if ($a === '' && $b === '') return '';
                return $b === '' ? $a : ($a . ' / ' . $b);
            };
            return json([
                'code'      => 0,
                'primary'   => $fmt($primary),
                'secondary' => $fmt($second),
            ]);
        } catch (\Exception $e) {
            return json(['code' => 1, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * 一键同步模板列表
     * 接口：cgi-bin/template/get_all_private_template
     */
    public function syncTpl()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中填写 AppID/AppSecret/Token。');
        }
        try {
            $resp = WeChatFactory::template()->getAllPrivateTemplate();
            $tpls = isset($resp['template_list']) ? $resp['template_list'] : [];
            $now  = time();
            $okIds = [];
            foreach ($tpls as $t) {
                $row = [
                    'template_id'      => $t['template_id'],
                    'title'            => isset($t['title']) ? $t['title'] : '',
                    'primary_industry' => isset($t['primary_industry']) ? $t['primary_industry'] : '',
                    'deputy_industry'  => isset($t['deputy_industry']) ? $t['deputy_industry'] : '',
                    'content'          => isset($t['content']) ? $t['content'] : '',
                    'example'          => isset($t['example']) ? $t['example'] : '',
                    'updatetime'       => $now,
                ];
                $exist = $this->modelClass->where('template_id', $row['template_id'])->find();
                if ($exist) {
                    $this->modelClass->where('template_id', $row['template_id'])->update($row);
                } else {
                    $row['inputtime'] = $now;
                    $this->modelClass->insert($row);
                }
                $okIds[] = $row['template_id'];
            }
            // 清理已删除的模板
            if (!empty($okIds)) {
                $this->modelClass->where('template_id', 'not in', $okIds)->delete();
            }
            $this->success('同步完成，共 ' . count($tpls) . ' 个模板。');
        } catch (\think\exception\HttpResponseException $e) {
            // success/error 内部通过抛出 HttpResponseException 终止请求，必须放行
            throw $e;
        } catch (\Exception $e) {
            $this->error('同步失败：' . $e->getMessage());
        }
    }

    /**
     * 删除本地模板（不删除微信端）
     */
    public function del()
    {
        $id = $this->request->param('id/d', 0);
        if ($id <= 0) {
            $this->error('参数错误');
        }
        if ($this->modelClass->where('id', $id)->delete()) {
            $this->success('删除成功');
        } else {
            $this->error('删除失败');
        }
    }
}
