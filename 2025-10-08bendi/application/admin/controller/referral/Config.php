<?php

namespace app\admin\controller\referral;

use app\common\controller\Backend;
use app\common\library\ReferralService;
use think\Db;
use think\Exception;

/**
 * 推荐配置管理控制器
 * Class Config
 * @package app\admin\controller\referral
 */
class Config extends Backend
{
    protected $model = null;
    protected $noNeedLogin = [];
    protected $noNeedRight = [];

    public function _initialize()
    {
        parent::_initialize();
    }

    /**
     * 推荐配置管理
     */
    public function index()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post();
            
            try {
                $data = [
                    'name' => $params['name'] ?? 'Default Config',
                    'reward_rate' => $params['reward_rate'] ?? 10.00,
                    'min_profit_amount' => $params['min_profit_amount'] ?? 1.00,
                    'max_reward_amount' => $params['max_reward_amount'] ?? 0.00,
                    'is_active' => $params['is_active'] ?? 1,
                    'description' => $params['description'] ?? '',
                    'updatetime' => time()
                ];
                
                if (isset($params['id']) && $params['id']) {
                    // 更新配置
                    $result = Db::name('referral_config')->where('id', $params['id'])->update($data);
                } else {
                    // 新增配置
                    $data['createtime'] = time();
                    $result = Db::name('referral_config')->insert($data);
                }
                
                if ($result) {
                    return json(['code' => 1, 'msg' => '操作成功']);
                } else {
                    return json(['code' => 0, 'msg' => '操作失败']);
                }
            } catch (Exception $e) {
                return json(['code' => 0, 'msg' => $e->getMessage()]);
            }
        }
        
        if ($this->request->isAjax()) {
            $list = Db::name('referral_config')->order('id desc')->select();
            return json(['code' => 1, 'msg' => '获取成功', 'data' => $list]);
        }
        
        return $this->view->fetch();
    }

    /**
     * 保存推荐配置（与权限节点 referral/config/save 对齐）
     */
    public function save()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式错误']);
        }

        $params = $this->request->post();
        $resp = ReferralService::saveReferralConfig($params);
        return json($resp);
    }
}