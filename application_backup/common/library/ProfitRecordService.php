<?php

namespace app\common\library;

use think\Db;

/**
 * 分润记录权限过滤服务
 * - 管理员：不限制
 * - 非管理员：仅显示当前用户作为分润用户的记录（profit_user_id = 当前用户ID）
 * - 无用户：返回空集（使用 profit_user_id = -1，避免关联查询时 id 字段产生歧义）
 */
class ProfitRecordService
{
    /**
     * 在分润记录查询上应用权限过滤
     * @param \think\Model|\think\db\Query $query Profitrecord 查询构造器
     * @param int|null $currentUserId 当前用户ID（可选）
     * @return void
     */
    public function applyPermissionFilter($query, $currentUserId = null)
    {
        $uid = $currentUserId ?? $this->getCurrentUserId();

        // 管理员不过滤
        if ($this->isAdmin($uid)) {
            return;
        }

        if (!$uid) {
            // 无用户信息时不返回任何数据（避免与关联查询产生主键歧义，用 profit_user_id 过滤）
            $query->where('profit_user_id', -1);
            return;
        }

        // 非管理员：仅显示自己作为分润用户的记录
        $query->where('profit_user_id', '=', $uid);
    }

    /**
     * 是否管理员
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
            // 优先从 Session 获取
            $sessionUserId = session('admin.id');
            if ($sessionUserId) {
                return (int)$sessionUserId;
            }

            // 备用：通过 Admin Auth 获取
            if (class_exists('app\\admin\\library\\Auth')) {
                $auth = \app\admin\library\Auth::instance();
                if (method_exists($auth, 'getUserInfo')) {
                    $info = $auth->getUserInfo();
                    if (is_array($info) && isset($info['id'])) {
                        return (int)$info['id'];
                    }
                }
                if (isset($auth->id)) {
                    return (int)$auth->id;
                }
            }
        } catch (\Throwable $e) {
            // 忽略异常
        }
        return null;
    }
}