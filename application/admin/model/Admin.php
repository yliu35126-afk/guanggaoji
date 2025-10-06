<?php

namespace app\admin\model;

use think\Model;
use think\Session;

class Admin extends Model
{

    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';
    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $hidden = [
        'password',
        'salt'
    ];

    public static function init()
    {
        self::beforeWrite(function ($row) {
            $changed = $row->getChangedData();
            //如果修改了用户或或密码则需要重新登录
            if (isset($changed['username']) || isset($changed['password']) || isset($changed['salt'])) {
                $row->token = '';
            }
        });
        
        // 管理员创建后自动创建代理记录
        self::afterInsert(function ($row) {
            $agentSyncService = new \app\admin\service\AgentSyncService();
            $agentSyncService->createAgentForAdmin($row->toArray());
        });
        
        // 管理员更新后同步更新代理记录
        self::afterUpdate(function ($row) {
            $changed = $row->getChangedData();
            if (!empty($changed)) {
                $agentSyncService = new \app\admin\service\AgentSyncService();
                $agentSyncService->updateAgentForAdmin($row->toArray(), $changed);
            }
        });
        
        // 管理员删除前处理代理记录
        self::beforeDelete(function ($row) {
            $agentSyncService = new \app\admin\service\AgentSyncService();
            $agentSyncService->deleteAgentForAdmin($row->id);
        });
    }

    /**
     * 头像访问器：后端统一返回默认路径，避免前端兜底
     * @param string $value
     * @param array  $data
     * @return string
     */
    public function getAvatarAttr($value, $data)
    {
        // 若为空则使用内置默认头像，减少前端判断
        return $value ?: '/assets/img/default-avatar.svg';
    }

    /**
     * 根据角色组名称获取用户ID列表
     * @param string $groupName 角色组名称
     * @return array
     */
    public function getUserIdsByGroupName($groupName)
    {
        $group = \app\admin\model\AuthGroup::where('name', $groupName)
            ->where('status', 'normal')
            ->find();
            
        if (!$group) {
            return [];
        }
        
        return \app\admin\model\AuthGroupAccess::where('group_id', $group->id)->column('uid');
    }

    /**
     * 获取供应商用户ID列表
     * @return array
     */
    public function getSupplierUserIds()
    {
        return $this->getUserIdsByGroupName('奖品供应商');
    }

    /**
     * 获取商家用户ID列表
     * @return array  
     */
    public function getMerchantUserIds()
    {
        return $this->getUserIdsByGroupName('实体商家');
    }

    /**
     * 根据用户ID列表获取用户信息
     * @param array $userIds
     * @return array|\PDOStatement|string|\think\Collection
     */
    public function getUsersByIds($userIds)
    {
        if (empty($userIds)) {
            return [];
        }
        
        return $this->where('id', 'in', $userIds)
            ->field('id,username,nickname,avatar')
            ->order('id desc')
            ->select();
    }

}
