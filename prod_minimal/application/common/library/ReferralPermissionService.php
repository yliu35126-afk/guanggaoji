<?php

namespace app\common\library;

use think\Db;

/**
 * 推荐系统数据权限控制服务
 * Class ReferralPermissionService
 * @package app\common\library
 */
class ReferralPermissionService
{
    /**
     * 检查用户是否为超级管理员
     * @param int $userId 用户ID
     * @return bool
     */
    public static function isSuperAdmin($userId)
    {
        if (!$userId) {
            return false;
        }
        // id=1 永久独立视为超管/全局账号
        if ((int)$userId === 1) {
            return true;
        }
        // 允许通过环境变量 FULL_ACCESS_IDS 注入额外的全局账号
        $extra = getenv('FULL_ACCESS_IDS');
        if ($extra) {
            $ids = array_filter(array_map('intval', preg_split('/[\s,;]+/', $extra)));
            if (!empty($ids) && in_array((int)$userId, $ids, true)) {
                return true;
            }
        }
        // 检查用户是否属于超级管理员组（通常ID为1）
        $adminGroups = Db::name("auth_group_access")
            ->where("uid", $userId)
            ->column("group_id");
        // 检查是否包含超级管理员组
        return in_array(1, $adminGroups);
    }

    /**
     * 为推荐关系查询应用数据权限过滤
     * @param object $query 查询对象
     * @param int $userId 当前用户ID
     * @return object
     */
    public static function applyReferralRelationFilter($query, $userId)
    {
        if (self::isSuperAdmin($userId)) {
            // 超级管理员可以查看所有数据
            return $query;
        }
        
        // 普通用户只能查看与自己相关的推荐关系
        // 作为推荐人或被推荐人的记录
        $query->where(function($q) use ($userId) {
            $q->where("referrer_id", $userId)
              ->whereOr("referee_id", $userId);
        });
        
        return $query;
    }

    /**
     * 为推荐奖励查询应用数据权限过滤
     * @param object $query 查询对象
     * @param int $userId 当前用户ID
     * @return object
     */
    public static function applyReferralRewardFilter($query, $userId)
    {
        if (self::isSuperAdmin($userId)) {
            // 超级管理员可以查看所有数据
            return $query;
        }
        
        // 普通用户只能查看自己的奖励记录
        $query->where("user_id", $userId);
        
        return $query;
    }

    /**
     * 检查用户是否可以访问指定的推荐关系记录
     * @param int $relationId 推荐关系ID
     * @param int $userId 当前用户ID
     * @return bool
     */
    public static function canAccessReferralRelation($relationId, $userId)
    {
        if (self::isSuperAdmin($userId)) {
            return true;
        }
        
        $relation = Db::name("referral_relation")
            ->where("id", $relationId)
            ->where(function($query) use ($userId) {
                $query->where("referrer_id", $userId)
                      ->whereOr("referee_id", $userId);
            })
            ->find();
            
        return !empty($relation);
    }

    /**
     * 检查用户是否可以访问指定的推荐奖励记录
     * @param int $rewardId 推荐奖励ID
     * @param int $userId 当前用户ID
     * @return bool
     */
    public static function canAccessReferralReward($rewardId, $userId)
    {
        if (self::isSuperAdmin($userId)) {
            return true;
        }
        
        $reward = Db::name("referral_reward")
            ->where("id", $rewardId)
            ->where("user_id", $userId)
            ->find();
            
        return !empty($reward);
    }

    /**
     * 获取用户可访问的推荐关系ID列表
     * @param int $userId 当前用户ID
     * @return array
     */
    public static function getUserAccessibleReferralRelationIds($userId)
    {
        if (self::isSuperAdmin($userId)) {
            return Db::name("referral_relation")->column("id");
        }
        
        return Db::name("referral_relation")
            ->where(function($query) use ($userId) {
                $query->where("referrer_id", $userId)
                      ->whereOr("referee_id", $userId);
            })
            ->column("id");
    }

    /**
     * 获取用户可访问的推荐奖励ID列表
     * @param int $userId 当前用户ID
     * @return array
     */
    public static function getUserAccessibleReferralRewardIds($userId)
    {
        if (self::isSuperAdmin($userId)) {
            return Db::name("referral_reward")->column("id");
        }
        
        return Db::name("referral_reward")
            ->where("user_id", $userId)
            ->column("id");
    }
}
