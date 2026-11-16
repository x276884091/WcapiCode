<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号粉丝管理（含一键同步）
// +----------------------------------------------------------------------
namespace app\wechatgzh\controller;

use app\common\controller\Adminbase;
use app\wechatgzh\library\WeChatFactory;
use app\wechatgzh\model\Fans as Fans_Model;
use app\wechatgzh\model\FansTag as FansTag_Model;

class Fans extends Adminbase
{
    /**
     * @var Fans_Model
     */
    protected $modelClass;

    /**
     * @var FansTag_Model
     */
    protected $tagModel;

    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new Fans_Model;
        $this->tagModel   = new FansTag_Model;
    }

    /**
     * 粉丝列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $page  = $this->request->param('page/d', 1);
            $limit = $this->request->param('limit/d', 20);
            $kw    = trim($this->request->param('keyword', ''));
            $tagid = $this->request->param('tagid/d', 0);

            $where = [];
            if ($kw !== '') {
                $where[] = ['nickname|openid|remark', 'like', '%' . $kw . '%'];
            }
            if ($tagid > 0) {
                $where[] = ['tagid_list', 'like', '%,' . $tagid . ',%'];
            }
            $count = $this->modelClass->where($where)->count();
            $list  = $this->modelClass->where($where)
                ->order('subscribe_time', 'desc')
                ->page($page, $limit)
                ->select();
            // 标签字典
            $tags = $this->tagModel->column('name', 'tagid');
            foreach ($list as $k => $v) {
                $names = [];
                $ids   = array_filter(explode(',', trim($v['tagid_list'], ',')));
                foreach ($ids as $id) {
                    if (isset($tags[$id])) {
                        $names[] = $tags[$id];
                    }
                }
                $list[$k]['_tag_names']      = implode('，', $names);
                $list[$k]['_subscribe_text'] = $v['subscribe'] ? '关注中' : '已取关';
            }
            return json(['code' => 0, 'msg' => '', 'count' => $count, 'data' => $list]);
        }
        $this->assign('tags', $this->tagModel->order('tagid', 'asc')->select());
        return $this->fetch();
    }

    /**
     * 一键同步标签
     * 接口：/cgi-bin/tags/get
     */
    public function syncTag()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中填写 AppID/AppSecret/Token。');
        }
        try {
            $resp = WeChatFactory::tags()->getTags();
            $tags = isset($resp['tags']) ? $resp['tags'] : [];
            $now  = time();
            $okIds = [];
            foreach ($tags as $t) {
                $row = [
                    'tagid'      => intval($t['id']),
                    'name'       => $t['name'],
                    'count'      => intval($t['count']),
                    'updatetime' => $now,
                ];
                $exist = $this->tagModel->where('tagid', $row['tagid'])->find();
                if ($exist) {
                    $this->tagModel->where('tagid', $row['tagid'])->update($row);
                } else {
                    $row['inputtime'] = $now;
                    $this->tagModel->insert($row);
                }
                $okIds[] = $row['tagid'];
            }
            // 删除微信端已不存在的本地标签
            if (!empty($okIds)) {
                $this->tagModel->where('tagid', 'not in', $okIds)->delete();
            }
            $this->success('同步标签完成，共 ' . count($tags) . ' 个。');
        } catch (\think\exception\HttpResponseException $e) {
            // success/error 内部通过抛出 HttpResponseException 终止请求，必须放行
            throw $e;
        } catch (\Exception $e) {
            $this->error('同步失败：' . $e->getMessage());
        }
    }

    /**
     * 一键同步粉丝
     * 流程：cgi-bin/user/get -> 分批调用 cgi-bin/user/info/batchget
     */
    public function syncFans()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中填写 AppID/AppSecret/Token。');
        }
        try {
            $userApi    = WeChatFactory::user();
            $allOpenids = [];
            $next       = '';
            // 翻页获取全部 openid
            do {
                $resp = $userApi->getUserList($next);
                if (!empty($resp['data']['openid'])) {
                    foreach ($resp['data']['openid'] as $oid) {
                        $allOpenids[] = $oid;
                    }
                }
                $next = isset($resp['next_openid']) ? $resp['next_openid'] : '';
                $total = isset($resp['total']) ? intval($resp['total']) : 0;
            } while ($next && count($allOpenids) < $total);

            $now     = time();
            $success = 0;
            // 每 100 个一批获取详细信息
            foreach (array_chunk($allOpenids, 100) as $batch) {
                $detail = $userApi->getBatchUserInfo($batch);
                if (empty($detail['user_info_list'])) {
                    continue;
                }
                foreach ($detail['user_info_list'] as $u) {
                    if (empty($u['openid'])) {
                        continue;
                    }
                    // 注意：自 2021-11-17 起，微信对未做 snsapi_userinfo 网页授权的粉丝，
                    // user/info 与 user/info/batchget 接口的 nickname / headimgurl / sex /
                    // country / province / city / language 一律返回空字符串/0，这是平台限制。
                    // 因此这里对这些字段做"非空才覆盖"，避免把之前通过 OAuth 拿到的真实信息冲掉。
                    $row = [
                        'openid'          => $u['openid'],
                        'subscribe'       => isset($u['subscribe']) ? intval($u['subscribe']) : 1,
                        'subscribe_time'  => isset($u['subscribe_time']) ? intval($u['subscribe_time']) : 0,
                        'subscribe_scene' => isset($u['subscribe_scene']) ? $u['subscribe_scene'] : '',
                        'tagid_list'      => !empty($u['tagid_list']) ? ',' . implode(',', $u['tagid_list']) . ',' : '',
                        'remark'          => isset($u['remark']) ? $u['remark'] : '',
                        'updatetime'      => $now,
                    ];
                    // 仅在接口实际返回非空时更新（保护授权后写入的真实昵称/头像/性别/地区）
                    if (!empty($u['unionid']))    $row['unionid']    = $u['unionid'];
                    if (!empty($u['nickname']))   $row['nickname']   = $u['nickname'];
                    if (!empty($u['headimgurl'])) $row['headimgurl'] = $u['headimgurl'];
                    if (!empty($u['sex']))        $row['sex']        = intval($u['sex']);
                    if (!empty($u['country']))    $row['country']    = $u['country'];
                    if (!empty($u['province']))   $row['province']   = $u['province'];
                    if (!empty($u['city']))       $row['city']       = $u['city'];
                    $exist = $this->modelClass->where('openid', $row['openid'])->find();
                    if ($exist) {
                        $this->modelClass->where('openid', $row['openid'])->update($row);
                    } else {
                        $row['inputtime'] = $now;
                        $this->modelClass->insert($row);
                    }
                    $success++;
                }
            }
            $this->success('同步粉丝完成，共 ' . $success . ' 人。');
        } catch (\think\exception\HttpResponseException $e) {
            // success/error 内部通过抛出 HttpResponseException 终止请求，必须放行
            throw $e;
        } catch (\Exception $e) {
            $this->error('同步失败：' . $e->getMessage());
        }
    }
}
