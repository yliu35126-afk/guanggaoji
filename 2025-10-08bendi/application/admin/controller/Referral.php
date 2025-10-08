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
    protected $noNeedRight = [];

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
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $result = ReferralService::getReferralRelationsList($where, $sort, $order, $limit, $this->auth->id);
            return json($result);
        }
        return $this->view->fetch();
    }

    /**
     * 推荐关系管理主页面 (referral方法)
     */
    public function referral()
    {
        if ($this->request->isAjax()) {
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $result = ReferralService::getReferralRelationsList($where, $sort, $order, $limit, $this->auth->id);
            return json($result);
        }
        return $this->view->fetch();
    }

    /**
     * 推荐奖励记录
     */
    public function reward()
    {
        if ($this->request->isAjax()) {
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $result = ReferralService::getReferralRewardsList($where, $sort, $order, $limit, $this->auth->id);
            return json($result);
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
            $resp = ReferralService::saveReferralConfig($params);
            return json($resp);
        }
        
        if ($this->request->isAjax()) {
            $list = ReferralService::getReferralConfigList();
            return json(['code' => 1, 'msg' => '获取成功', 'data' => $list]);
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
            if (!$userId) {
                return json(['code' => 0, 'msg' => '用户ID不能为空']);
            }
            $resp = ReferralService::assignReferralCode($userId);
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
                    return json(['code' => 1, 'msg' => '推荐关系建立成功']);
                } else {
                    return json(['code' => 0, 'msg' => '推荐关系建立失败']);
                }
            } catch (Exception $e) {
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

            if (!$referralCode && !$userId) {
                return json(['code' => 0, 'msg' => '推荐码或用户ID必须提供其一']);
            }

            $resp = ReferralService::generateReferralQrcode($referralCode, $userId, $page);
            return json($resp);
        }

        return json(['code' => 0, 'msg' => '请求方式错误']);
    }
}