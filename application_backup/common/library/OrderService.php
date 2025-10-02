<?php

namespace app\common\library;

use app\admin\model\Device;
use app\admin\model\Order as OrderModel;
use think\Db;

class OrderService
{
    /**
     * 根据当前用户的设备权限，过滤订单查询，仅展示与其相关的设备的订单
     * - 管理员不做限制
     * - 其他角色根据 Device 表的角色字段匹配 device_id
     *
     * @param \think\Model|\think\db\Query $query 订单查询构造器（已含基础 where）
     * @param int|null $currentUserId 当前用户ID
     * @return void
     */
    public function applyDevicePermissionFilter($query, $currentUserId = null)
    {
        // 管理员不过滤
        if ($this->isAdmin($currentUserId)) {
            return;
        }

        $uid = $currentUserId ?? $this->getCurrentUserId();
        if (!$uid) {
            // 无用户信息时不返回任何数据（避免与关联查询产生主键歧义，用 device_id 过滤）
            $query->where('device_id', -1);
            return;
        }

        $deviceIds = $this->getAccessibleDeviceIds($uid);
        if (empty($deviceIds)) {
            // 无可访问设备，返回空（避免与关联查询产生主键歧义，用 device_id 过滤）
            $query->where('device_id', -1);
            return;
        }

        // 当订单模型存在 device_id 字段时，直接按 device_id 过滤（不使用表别名前缀，避免SQL错误）
        $query->where('device_id', 'in', $deviceIds);
    }

    /**
     * 获取用户可访问的设备ID集合
     *
     * @param int $userId
     * @return array
     */
    public function getAccessibleDeviceIds($userId)
    {
        // 设备关联字段映射，保持与 PermissionService::canAccessDevice 一致
        $fields = [
            'sheng_daili_id',
            'shi_daili_id',
            'quxian_daili_id',
            'shebei_goumaizhe_id',
            'shebei_pushezhe_id',
            'shiti_shangjia_id',
            'jiangpin_gongyingshang_id',
        ];

        $ids = [];
        foreach ($fields as $field) {
            $list = Device::where($field, $userId)->column('id');
            if (!empty($list)) {
                $ids = array_merge($ids, $list);
            }
        }
        $ids = array_values(array_unique($ids));
        return $ids;
    }

    /**
     * 是否管理员
     * @param int|null $userId
     * @return bool
     */
    public function isAdmin($userId = null): bool
    {
        try {
            $uid = $userId ?? $this->getCurrentUserId();
            if (!$uid) {
                return false;
            }
            return PermissionService::isAdmin($uid);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 获取当前登录用户ID
     */
    public function getCurrentUserId(): ?int
    {
        try {
            // 优先从 Session 获取（避免使用动态属性导致IDE告警）
            $sessionUserId = session('admin.id');
            if ($sessionUserId) {
                return (int)$sessionUserId;
            }

            // 备用：通过 Admin Auth 获取
            if (class_exists('app\\admin\\library\\Auth')) {
                $auth = \app\admin\library\Auth::instance();
                // 优先从用户信息数组中读取
                if (method_exists($auth, 'getUserInfo')) {
                    $info = $auth->getUserInfo();
                    if (is_array($info) && isset($info['id'])) {
                        return (int)$info['id'];
                    }
                }
                // 回退到属性（如存在）
                if (isset($auth->id)) {
                    return (int)$auth->id;
                }
            }
        } catch (\Throwable $e) {
            // 忽略获取用户信息的异常，返回空
        }
        return null;
    }
}