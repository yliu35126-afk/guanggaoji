<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use app\common\library\ReferralService;
use app\common\model\ReferralRelation;
use think\Db;
use think\Exception;
use app\common\library\ReferralPermissionService;

use think\exception\PDOException;

/**
 * 推荐管理控制器
 * Class Referral
 * @package app\admin\controller
 */
class Referral extends Backend
{
    protected $model = null;
    protected $noNeedLogin = [];
    // 对所有已登录角色开放的动作：推荐关系列表、推荐奖励列表、统计、推荐主页面
    // 以及建立关系、生成推荐码与二维码、扫码确认绑定
    protected $noNeedRight = [
        'index', 'reward', 'stats', 'referral',
        'add', 'createRelation', 'generateCode', 'qrcode', 'confirmbind'
    ];

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new ReferralRelation();
    }

    /**
     * 推荐关系列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();
                \think\Log::record('[Referral.index] buildparams where=' . json_encode($where, JSON_UNESCAPED_UNICODE) .
                    ' sort=' . $sort . ' order=' . $order . ' offset=' . $offset . ' limit=' . $limit .
                    ' admin_id=' . ($this->auth ? $this->auth->id : 0) .
                    ' ip=' . $this->request->ip() . ' referer=' . ($this->request->header('referer') ?: '') .
                    ' url=' . $this->request->url(), 'info');
                $result = ReferralService::getReferralRelationsList($where, $sort, $order, $limit);
                return json($result);
            } catch (\Throwable $e) {
                // 保证表格拿到可解析的JSON，避免“未知的数据格式”
                \think\Log::error('[Referral.index] ' . $e->getMessage());
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 推荐关系管理主页面 (referral方法)
     */
    public function referral()
    {
        if ($this->request->isAjax()) {
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();
                \think\Log::record('[Referral.referral] buildparams where=' . json_encode($where, JSON_UNESCAPED_UNICODE) .
                    ' sort=' . $sort . ' order=' . $order . ' offset=' . $offset . ' limit=' . $limit .
                    ' admin_id=' . ($this->auth ? $this->auth->id : 0) .
                    ' ip=' . $this->request->ip() . ' referer=' . ($this->request->header('referer') ?: '') .
                    ' url=' . $this->request->url(), 'info');
                $result = ReferralService::getReferralRelationsList($where, $sort, $order, $limit);
                return json($result);
            } catch (\Throwable $e) {
                \think\Log::error('[Referral.referral] ' . $e->getMessage());
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 推荐奖励记录
     */
    public function reward()
    {
        if ($this->request->isAjax()) {
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();
                \think\Log::record('[Referral.reward] buildparams where=' . json_encode($where, JSON_UNESCAPED_UNICODE) .
                    ' sort=' . $sort . ' order=' . $order . ' offset=' . $offset . ' limit=' . $limit .
                    ' admin_id=' . ($this->auth ? $this->auth->id : 0) .
                    ' ip=' . $this->request->ip() . ' referer=' . ($this->request->header('referer') ?: '') .
                    ' url=' . $this->request->url(), 'info');
                $result = ReferralService::getReferralRewardsList($where, $sort, $order, $limit);
                return json($result);
            } catch (\Throwable $e) {
                \think\Log::error('[Referral.reward] ' . $e->getMessage());
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 推荐统计
     */
    public function stats()
    {
        if ($this->request->isAjax()) {
            $referrerId = $this->request->param('referrer_id');
            \think\Log::record('[Referral.stats] referrer_id=' . ($referrerId ?: 0) . ' admin_id=' . ($this->auth ? $this->auth->id : 0) .
                ' ip=' . $this->request->ip() . ' referer=' . ($this->request->header('referer') ?: '') .
                ' url=' . $this->request->url(), 'info');
            
            if ($referrerId) {
                // 获取指定推荐人的统计
                $stats = ReferralService::getReferralRewardStats($referrerId);
                $refereeList = ReferralService::getRefereeList($referrerId, 1, 10);
                
                return json([
                    'code' => 1,
                    'msg' => '获取成功',
                    'data' => [
                        'stats' => $stats,
                        'referee_list' => $refereeList
                    ]
                ]);
            } else {
                // 获取全局统计（下沉到服务层）
                $global = ReferralService::getGlobalReferralStats();
                return json([
                    'code' => 1,
                    'msg' => '获取成功',
                    'data' => $global
                ]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 推荐配置管理
     */
    public function config()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post();
            \think\Log::record('[Referral.config] POST params=' . json_encode($params, JSON_UNESCAPED_UNICODE) .
                ' admin_id=' . ($this->auth ? $this->auth->id : 0) . ' ip=' . $this->request->ip(), 'info');
            $resp = ReferralService::saveReferralConfig($params);
            return json($resp);
        }
        
        if ($this->request->isAjax()) {
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();
                \think\Log::record('[Referral.config] buildparams where=' . json_encode($where, JSON_UNESCAPED_UNICODE) .
                    ' sort=' . $sort . ' order=' . $order . ' offset=' . $offset . ' limit=' . $limit .
                    ' admin_id=' . ($this->auth ? $this->auth->id : 0) . ' url=' . $this->request->url(), 'info');
                $query = Db::name('referral_config')->where($where)->order($sort, $order);
                $list = $query->paginate($limit);
                return json(['total' => $list->total(), 'rows' => $list->items()]);
            } catch (\Throwable $e) {
                \think\Log::error('[Referral.config] ' . $e->getMessage());
                return json(['total' => 0, 'rows' => []]);
            }
        }
        
        return $this->view->fetch();
    }

    /**
     * 生成推荐码
     */
    public function generateCode()
    {
        if ($this->request->isPost()) {
            $userId = intval($this->request->param('user_id'));
            \think\Log::record('[Referral.generateCode] user_id=' . $userId . ' admin_id=' . ($this->auth ? $this->auth->id : 0) . ' ip=' . $this->request->ip(), 'info');
            if (!$userId) {
                return json(['code' => 0, 'msg' => '用户ID不能为空']);
            }
            $resp = ReferralService::assignReferralCode($userId);
            \think\Log::record('[Referral.generateCode] resp=' . json_encode($resp, JSON_UNESCAPED_UNICODE), 'info');
            return json($resp);
        }
        
        // GET请求返回生成推荐码页面
        if ($this->request->isGet()) {
            // 获取所有用户列表供选择
            $users = Db::name('admin')
                ->field('id, username, nickname')
                ->where('status', 'normal')
                ->select();
            
            $this->view->assign('users', $users);
            return $this->view->fetch('generate_code');
        }
        
        return json(['code' => 0, 'msg' => '请求方式错误']);
    }

    /**
     * 建立推荐关系
     */
    public function createRelation()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post();
            $referralCode = $params['referral_code'] ?? '';
            $refereeId = $params['referee_id'] ?? 0;
            $deviceId = $params['device_id'] ?? '';
            \think\Log::record('[Referral.createRelation] referral_code=' . $referralCode . ' referee_id=' . $refereeId . ' device_id=' . $deviceId .
                ' admin_id=' . ($this->auth ? $this->auth->id : 0) . ' ip=' . $this->request->ip(), 'info');
            
            if (empty($referralCode) || !$refereeId) {
                return json(['code' => 0, 'msg' => '推荐码和被推荐人ID不能为空']);
            }
            
            try {
                // 验证推荐码
                $referrer = ReferralService::validateReferralCode($referralCode);
                if (!$referrer) {
                    return json(['code' => 0, 'msg' => '推荐码无效']);
                }
                
                // 建立推荐关系
                $result = ReferralService::createReferralRelation(
                    $referrer['id'],
                    $refereeId,
                    $referralCode,
                    $deviceId
                );
                
                if ($result) {
                    \think\Log::record('[Referral.createRelation] 建立成功', 'info');
                    return json(['code' => 1, 'msg' => '推荐关系建立成功']);
                } else {
                    \think\Log::record('[Referral.createRelation] 建立失败', 'warning');
                    return json(['code' => 0, 'msg' => '推荐关系建立失败']);
                }
            } catch (Exception $e) {
                \think\Log::record('[Referral.createRelation] 异常：' . $e->getMessage(), 'error');
                return json(['code' => 0, 'msg' => $e->getMessage()]);
            }
        }
        
        // GET请求返回建立推荐关系页面
        if ($this->request->isGet()) {
            return $this->view->fetch('add');
        }
        
        return json(['code' => 0, 'msg' => '请求方式错误']);
    }

    /**
     * 扫码后确认绑定（仅登录后台用户可见）
     * GET: 展示确认页；POST: 执行绑定
     */
    public function confirmbind()
    {
        if ($this->request->isPost()) {
            $referralCode = $this->request->post('referral', $this->request->post('referral_code', ''));
            $deviceId = $this->request->post('device_id', '');
            $refereeId = $this->auth ? intval($this->auth->id) : 0;
            \think\Log::record('[Referral.confirmbind] referral_code=' . $referralCode . ' referee_id=' . $refereeId . ' device_id=' . $deviceId . ' ip=' . $this->request->ip(), 'info');

            if (!$refereeId) {
                return json(['code' => 0, 'msg' => '未登录或无效的后台用户']);
            }
            if (!$referralCode) {
                return json(['code' => 0, 'msg' => '缺少推荐码']);
            }

            try {
                $referrer = ReferralService::validateReferralCode($referralCode);
                if (!$referrer) {
                    return json(['code' => 0, 'msg' => '推荐码无效']);
                }
                if ($referrer['id'] == $refereeId) {
                    return json(['code' => 0, 'msg' => '不能推荐自己']);
                }

                $ok = ReferralService::createReferralRelation($referrer['id'], $refereeId, $referralCode, $deviceId);
                if ($ok) {
                    \think\Log::record('[Referral.confirmbind] 绑定成功', 'info');
                    return json(['code' => 1, 'msg' => '绑定成功']);
                }
                \think\Log::record('[Referral.confirmbind] 绑定失败', 'warning');
                return json(['code' => 0, 'msg' => '绑定失败']);
            } catch (\Throwable $e) {
                \think\Log::record('[Referral.confirmbind] 异常：' . $e->getMessage(), 'error');
                return json(['code' => 0, 'msg' => $e->getMessage()]);
            }
        }

        // 展示确认绑定页面
        $referralCode = $this->request->get('referral', $this->request->get('referral_code', ''));
        $this->view->assign('referral', $referralCode);
        return $this->view->fetch('confirmbind');
    }

    /**
     * 编辑推荐关系
     */
    public function edit($ids = null)
    {
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        
        if (false === $this->request->isPost()) {
            // 获取关联的推荐人和被推荐人信息
            $referrer = Db::name('admin')->where('id', $row->referrer_id)->find();
            $referee = Db::name('admin')->where('id', $row->referee_id)->find();
            
            // 合并数据
            $row->referrer_username = $referrer['username'] ?? '';
            $row->referrer_nickname = $referrer['nickname'] ?? '';
            $row->referee_username = $referee['username'] ?? '';
            $row->referee_nickname = $referee['nickname'] ?? '';
            
            // 状态列表
            $statusList = [
                'normal' => '正常',
                'hidden' => '禁用'
            ];
            
            $this->view->assign('statusList', $statusList);
            $this->view->assign("row", $row);
            return $this->view->fetch();
        }
        
        $params = $this->request->post("row/a");
        if (!$params) {
            $this->error(__('Parameter %s can not be empty', ''));
        }
        
        try {
            $result = $row->validate(true)->save($params);
            if ($result === false) {
                $this->error($row->getError());
            }
        } catch (PDOException $e) {
            $this->error($e->getMessage());
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
        
        $this->success();
    }

    /**
     * 生成推荐二维码
     */
    public function qrcode()
    {
        if ($this->request->isPost()) {
            $referralCode = trim(strtoupper($this->request->post('referral_code', '')));
            $userId = intval($this->request->post('user_id', 0));
            $page = trim($this->request->post('page', 'pages/index/index'));
            \think\Log::record('[Referral.qrcode] referral_code=' . $referralCode . ' user_id=' . $userId . ' page=' . $page .
                ' admin_id=' . ($this->auth ? $this->auth->id : 0) . ' ip=' . $this->request->ip(), 'info');

            if (!$referralCode && !$userId) {
                return json(['code' => 0, 'msg' => '推荐码或用户ID必须提供其一']);
            }

            $resp = ReferralService::generateReferralQrcode($referralCode, $userId, $page);
            \think\Log::record('[Referral.qrcode] resp=' . json_encode($resp, JSON_UNESCAPED_UNICODE), 'info');
            return json($resp);
        }

        return json(['code' => 0, 'msg' => '请求方式错误']);
    }
}