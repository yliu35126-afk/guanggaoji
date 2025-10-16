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
     * 获取用户可访问的设备标识集合（device_id 字符串）
     *
     * 后台订单表按 device_id（字符串）关联设备，因此此处返回设备的 device_id 字段，
     * 而不是设备主键 id，避免类型不一致导致订单列表为空。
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

        $deviceIds = [];
        foreach ($fields as $field) {
            // 返回设备的 device_id（字符串标识），与订单表字段一致
            $list = Device::where($field, $userId)->column('device_id');
            if (!empty($list)) {
                $deviceIds = array_merge($deviceIds, array_filter(array_map('strval', $list)));
            }
        }
        $deviceIds = array_values(array_unique($deviceIds));
        return $deviceIds;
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
            // 兼容某些环境仅存储为数组的情况
            $sessionAdmin = session('admin');
            if (is_array($sessionAdmin) && isset($sessionAdmin['id'])) {
                return (int)$sessionAdmin['id'];
            }

            // 备用：通过 Admin Auth 获取
            if (class_exists('app\\admin\\library\\Auth')) {
                $auth = \app\admin\library\Auth::instance();
                // 1) 优先从 getUser() 获取（FastAdmin 常见实现）
                if (method_exists($auth, 'getUser')) {
                    $user = $auth->getUser();
                    if (is_array($user) && isset($user['id'])) {
                        return (int)$user['id'];
                    }
                    if (is_object($user)) {
                        if (isset($user->id)) {
                            return (int)$user->id;
                        }
                        if (method_exists($user, 'getAttr')) {
                            $id = $user->getAttr('id');
                            if ($id) {
                                return (int)$id;
                            }
                        }
                    }
                }
                // 2) 兼容旧版：仅在方法存在时调用，避免IDE报未定义方法
                if (method_exists($auth, 'getUserInfo')) {
                    $callable = [$auth, 'getUserInfo'];
                    $info = is_callable($callable) ? call_user_func($callable) : null;
                    if (is_array($info) && isset($info['id'])) {
                        return (int)$info['id'];
                    }
                }
                // 3) 回退到属性（使用 property_exists 检测，避免IDE告警）
                if (property_exists($auth, 'id')) {
                    return (int)$auth->id;
                }
            }
        } catch (\Throwable $e) {
            // 忽略获取用户信息的异常，返回空
        }
        return null;
    }
}