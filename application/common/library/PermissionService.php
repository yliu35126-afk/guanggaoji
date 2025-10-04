<?php

namespace app\common\library;

use app\admin\model\AuthGroup;
use app\admin\model\AuthGroupAccess;
use app\admin\model\Admin;
use think\Cache;

/**
 * 统一权限管理服务
 * 解决权限判断逻辑重复和不一致的问题
 */
class PermissionService
{
    // 角色组常量定义
    const ROLE_ADMIN = 'admin';
    const ROLE_SUPPLIER = 'supplier';
    const ROLE_MERCHANT = 'merchant';
    const ROLE_PROVINCE_AGENT = 'province_agent';
    const ROLE_CITY_AGENT = 'city_agent';
    const ROLE_COUNTY_AGENT = 'county_agent';
    const ROLE_DEVICE_BUYER = 'device_buyer';
    const ROLE_DEVICE_DEPLOYER = 'device_deployer';

    // 角色组名称映射
    private static $roleNameMapping = [
        self::ROLE_ADMIN => ['Admin group', '管理员', 'Administrator'],
        self::ROLE_SUPPLIER => ['奖品供应商'],
        self::ROLE_MERCHANT => ['实体商家'],
        self::ROLE_PROVINCE_AGENT => ['省代理'],
        self::ROLE_CITY_AGENT => ['市代理'],
        self::ROLE_COUNTY_AGENT => ['区县代理'],
        self::ROLE_DEVICE_BUYER => ['设备购买者'],
        self::ROLE_DEVICE_DEPLOYER => ['设备铺设者']
    ];

    // 缓存键前缀
    const CACHE_PREFIX = 'permission_';
    const CACHE_TTL = 300; // 5分钟缓存

    /**
     * 检查用户是否具有指定角色
     * @param int $userId 用户ID
     * @param string $role 角色常量
     * @return bool
     */
    public static function hasRole($userId, $role)
    {
        if (!$userId || !isset(self::$roleNameMapping[$role])) {
            return false;
        }

        // 尝试从缓存获取
        $cacheKey = self::CACHE_PREFIX . "user_{$userId}_role_{$role}";
        $cached = Cache::get($cacheKey);
        if ($cached !== false) {
            return (bool)$cached;
        }

        $result = false;
        $roleNames = self::$roleNameMapping[$role];

        foreach ($roleNames as $roleName) {
            $group = AuthGroup::where('name', $roleName)
                ->where('status', 'normal')
                ->find();

            if ($group) {
                $access = AuthGroupAccess::where('uid', $userId)
                    ->where('group_id', $group->id)
                    ->find();
                
                if ($access) {
                    $result = true;
                    break;
                }
            }
        }

        // 缓存结果
        Cache::set($cacheKey, $result ? 1 : 0, self::CACHE_TTL);
        return $result;
    }

    /**
     * 检查用户是否为管理员
     * @param int $userId 用户ID
     * @return bool
     */
    public static function isAdmin($userId)
    {
        if (!$userId) {
            return false;
        }

        // 尝试从缓存获取
        $cacheKey = self::CACHE_PREFIX . "user_{$userId}_is_admin";
        $cached = Cache::get($cacheKey);
        if ($cached !== false) {
            return (bool)$cached;
        }

        $result = false;

        // 方法1：直接检查是否属于Admin group (ID=1)
        $adminGroupAccess = AuthGroupAccess::where('uid', $userId)
            ->where('group_id', 1)
            ->find();
        if ($adminGroupAccess) {
            $result = true;
        } else {
            // 方法2：检查用户是否属于具有通配符权限的组
            $userGroups = AuthGroupAccess::where('uid', $userId)->select();
            foreach ($userGroups as $userGroup) {
                $group = AuthGroup::where('id', $userGroup->group_id)
                    ->where('status', 'normal')
                    ->where('rules', '*')
                    ->find();
                if ($group) {
                    $result = true;
                    break;
                }
            }

            // 方法3：按名称检查管理员角色组（备用方案）
            if (!$result) {
                $result = self::hasRole($userId, self::ROLE_ADMIN);
            }
        }

        // 缓存结果
        Cache::set($cacheKey, $result ? 1 : 0, self::CACHE_TTL);
        return $result;
    }

    /**
     * 检查用户是否为奖品供应商
     * @param int $userId 用户ID
     * @return bool
     */
    public static function isSupplier($userId)
    {
        return self::hasRole($userId, self::ROLE_SUPPLIER);
    }

    /**
     * 检查用户是否为实体商家
     * @param int $userId 用户ID
     * @return bool
     */
    public static function isMerchant($userId)
    {
        return self::hasRole($userId, self::ROLE_MERCHANT);
    }

    /**
     * 获取用户的所有角色
     * @param int $userId 用户ID
     * @return array
     */
    public static function getUserRoles($userId)
    {
        if (!$userId) {
            return [];
        }

        // 尝试从缓存获取
        $cacheKey = self::CACHE_PREFIX . "user_{$userId}_roles";
        $cached = Cache::get($cacheKey);
        if ($cached !== false) {
            return $cached;
        }

        $roles = [];
        foreach (self::$roleNameMapping as $role => $roleNames) {
            if (self::hasRole($userId, $role)) {
                $roles[] = $role;
            }
        }

        // 缓存结果
        Cache::set($cacheKey, $roles, self::CACHE_TTL);
        return $roles;
    }

    /**
     * 检查用户是否可以编辑指定奖品
     * @param array|object $prize 奖品数据
     * @param int $userId 用户ID
     * @return bool
     */
    public static function canEditPrize($prize, $userId)
    {
        if (!$userId) {
            return false;
        }

        // 管理员可以编辑所有奖品
        if (self::isAdmin($userId)) {
            return true;
        }

        $prizeData = is_object($prize) ? $prize->toArray() : $prize;

        // 获取用户角色
        $isSupplier = self::isSupplier($userId);
        $isMerchant = self::isMerchant($userId);
        
        // 供应商只能编辑自己创建的供应商产品
        if ($isSupplier && isset($prizeData['supplier_user_id']) && $prizeData['supplier_user_id'] == $userId) {
            return true;
        }
        
        // 商家只能编辑自己创建的商家产品，不能编辑供应商产品
        if ($isMerchant && isset($prizeData['merchant_user_id']) && $prizeData['merchant_user_id'] == $userId) {
            // 确保这不是供应商产品（即supplier_user_id为空或为0）
            if (empty($prizeData['supplier_user_id'])) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * 检查用户是否可以访问设备
     * @param array|object $device 设备数据
     * @param int $userId 用户ID
     * @return bool
     */
    public static function canAccessDevice($device, $userId)
    {
        if (!$userId) {
            return false;
        }

        // 管理员可以访问所有设备
        if (self::isAdmin($userId)) {
            return true;
        }

        $deviceData = is_object($device) ? $device->toArray() : $device;
        $userRoles = self::getUserRoles($userId);

        foreach ($userRoles as $role) {
            switch ($role) {
                case self::ROLE_PROVINCE_AGENT:
                    if (isset($deviceData['sheng_daili_id']) && $deviceData['sheng_daili_id'] == $userId) {
                        return true;
                    }
                    break;
                case self::ROLE_CITY_AGENT:
                    if (isset($deviceData['shi_daili_id']) && $deviceData['shi_daili_id'] == $userId) {
                        return true;
                    }
                    break;
                case self::ROLE_COUNTY_AGENT:
                    if (isset($deviceData['quxian_daili_id']) && $deviceData['quxian_daili_id'] == $userId) {
                        return true;
                    }
                    break;
                case self::ROLE_DEVICE_BUYER:
                    if (isset($deviceData['shebei_goumaizhe_id']) && $deviceData['shebei_goumaizhe_id'] == $userId) {
                        return true;
                    }
                    break;
                case self::ROLE_DEVICE_DEPLOYER:
                    if (isset($deviceData['shebei_pushezhe_id']) && $deviceData['shebei_pushezhe_id'] == $userId) {
                        return true;
                    }
                    break;
                case self::ROLE_MERCHANT:
                    if (isset($deviceData['shiti_shangjia_id']) && $deviceData['shiti_shangjia_id'] == $userId) {
                        return true;
                    }
                    break;
                case self::ROLE_SUPPLIER:
                    if (isset($deviceData['jiangpin_gongyingshang_id']) && $deviceData['jiangpin_gongyingshang_id'] == $userId) {
                        return true;
                    }
                    break;
            }
        }

        return false;
    }

    /**
     * 获取指定角色的用户列表
     * @param string $role 角色常量
     * @return array
     */
    public static function getRoleUsers($role)
    {
        if (!isset(self::$roleNameMapping[$role])) {
            return [];
        }

        // 尝试从缓存获取
        $cacheKey = self::CACHE_PREFIX . "role_{$role}_users";
        $cached = Cache::get($cacheKey);
        if ($cached !== false) {
            return $cached;
        }

        $users = [];
        $roleNames = self::$roleNameMapping[$role];

        foreach ($roleNames as $roleName) {
            $group = AuthGroup::where('name', $roleName)
                ->where('status', 'normal')
                ->find();

            if ($group) {
                $roleUsers = Admin::alias('a')
                    ->join('fa_auth_group_access aga', 'a.id = aga.uid')
                    ->where('aga.group_id', $group->id)
                    ->where('a.status', 'normal')
                    ->field('a.id, a.username, a.nickname')
                    ->select();

                foreach ($roleUsers as $user) {
                    $users[$user['id']] = $user['nickname'] ?: $user['username'];
                }
            }
        }

        // 缓存结果
        Cache::set($cacheKey, $users, self::CACHE_TTL);
        return $users;
    }

    /**
     * 清除用户权限缓存
     * @param int $userId 用户ID
     */
    public static function clearUserCache($userId)
    {
        if (!$userId) {
            return;
        }

        $patterns = [
            self::CACHE_PREFIX . "user_{$userId}_*"
        ];

        foreach ($patterns as $pattern) {
            Cache::clear($pattern);
        }
    }

    /**
     * 清除角色缓存
     * @param string $role 角色常量
     */
    public static function clearRoleCache($role = null)
    {
        if ($role) {
            Cache::clear(self::CACHE_PREFIX . "role_{$role}_*");
        } else {
            Cache::clear(self::CACHE_PREFIX . "role_*");
        }
    }

    /**
     * 清除所有权限缓存
     */
    public static function clearAllCache()
    {
        Cache::clear(self::CACHE_PREFIX . "*");
    }
}