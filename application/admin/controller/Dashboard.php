<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

class Dashboard extends Backend
{
    public function index()
    {
        $uid = $this->auth->id;

        // 角色识别
        $perm = \app\common\library\PermissionService::class;
        $isAdmin = \app\common\library\PermissionService::isAdmin($uid);
        $isMerchant = \app\common\library\PermissionService::isMerchant($uid);
        $isSupplier = \app\common\library\PermissionService::isSupplier($uid);
        $isProvinceAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_PROVINCE_AGENT);
        $isCityAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_CITY_AGENT);
        $isCountyAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_COUNTY_AGENT);
        $isDeviceBuyer = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_DEVICE_BUYER);
        $isDeviceDeployer = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_DEVICE_DEPLOYER);

        // 时间范围（今日）
        $start = strtotime(date('Y-m-d'));
        $end = strtotime(date('Y-m-d') . ' 23:59:59');

        // 通用概览
        $summary = [
            'total_devices' => (int)Db::name('device')->count(),
            'orders_today' => (int)Db::name('order')->where('createtime', 'between', [$start, $end])->count(),
            'paid_amount_today' => (float)Db::name('order')->where('createtime', 'between', [$start, $end])->where('pay_status', 'paid')->sum('order_amount'),
            'enabled_prizes' => (int)Db::name('prize')->where('status', 1)->count(),
        ];

        // 商家视角
        $merchant = null;
        if ($isMerchant || $isAdmin) {
            $merchantDeviceCount = (int)Db::name('device')->where('shiti_shangjia_id', $uid)->count();
            $merchantOrdersToday = (int)Db::name('order')
                ->alias('o')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->where('d.shiti_shangjia_id', $uid)
                ->where('o.createtime', 'between', [$start, $end])
                ->count();
            $merchantPaidAmountToday = (float)Db::name('order')
                ->alias('o')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->where('d.shiti_shangjia_id', $uid)
                ->where('o.pay_status', 'paid')
                ->where('o.createtime', 'between', [$start, $end])
                ->sum('o.order_amount');

            $merchant = [
                'device_count' => $merchantDeviceCount,
                'orders_today' => $merchantOrdersToday,
                'paid_amount_today' => $merchantPaidAmountToday,
            ];
        }

        // 供应商视角
        $supplier = null;
        if ($isSupplier || $isAdmin) {
            $supplierPrizeCount = (int)Db::name('prize')->where('supplier_user_id', $uid)->count();
            $supplierEnabledPrizeCount = (int)Db::name('prize')->where('supplier_user_id', $uid)->where('status', 1)->count();
            // 关联设备（绑定了该供应商）
            $supplierDeviceCount = (int)Db::name('device')
                ->whereRaw("JSON_SEARCH(jiangpin_gongyingshang_ids, 'one', ?, NULL) IS NOT NULL", [$uid])
                ->count();

            $supplier = [
                'prize_count' => $supplierPrizeCount,
                'enabled_prize_count' => $supplierEnabledPrizeCount,
                'bound_device_count' => $supplierDeviceCount,
            ];
        }

        // 代理视角（省/市/区县）
        $agent = null;
        if ($isProvinceAgent || $isCityAgent || $isCountyAgent || $isAdmin) {
            // 获取可管理的地区编码集合
            $devicePermissionService = new \app\admin\service\DevicePermissionService();
            $manageableAreas = $devicePermissionService->getUserManageableAreaIds($uid);

            $agentDeviceCount = 0;
            $agentPaidAmountToday = 0.0;
            if (!empty($manageableAreas)) {
                // 统计设备（按地区编码匹配）
                $agentDeviceCount = (int)Db::name('device')
                    ->where(function($query) use ($manageableAreas) {
                        $query->whereIn('province_code', $manageableAreas)
                              ->whereOr('city_code', 'in', $manageableAreas)
                              ->whereOr('district_code', 'in', $manageableAreas);
                    })
                    ->count();

                // 统计今日已支付金额（关联设备在可管理地区）
                $agentPaidAmountToday = (float)Db::name('order')
                    ->alias('o')
                    ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                    ->where('o.pay_status', 'paid')
                    ->where('o.createtime', 'between', [$start, $end])
                    ->where(function($query) use ($manageableAreas) {
                        $query->whereIn('d.province_code', $manageableAreas)
                              ->whereOr('d.city_code', 'in', $manageableAreas)
                              ->whereOr('d.district_code', 'in', $manageableAreas);
                    })
                    ->sum('o.order_amount');
            }

            $agent = [
                'device_count' => $agentDeviceCount,
                'paid_amount_today' => $agentPaidAmountToday,
            ];
        }

        // 设备购买者 / 铺设者视角
        $buyer = null;
        if ($isDeviceBuyer || $isAdmin) {
            $buyerDeviceCount = (int)Db::name('device')->where('shebei_goumaizhe_id', $uid)->count();
            $buyer = [ 'device_count' => $buyerDeviceCount ];
        }
        $deployer = null;
        if ($isDeviceDeployer || $isAdmin) {
            $deployerDeviceCount = (int)Db::name('device')->where('shebei_pushezhe_id', $uid)->count();
            $deployer = [ 'device_count' => $deployerDeviceCount ];
        }

        $this->view->assign('summary', $summary);
        $this->view->assign('isAdmin', $isAdmin);
        $this->view->assign('isMerchant', $isMerchant);
        $this->view->assign('isSupplier', $isSupplier);
        $this->view->assign('isAgent', ($isProvinceAgent || $isCityAgent || $isCountyAgent));
        $this->view->assign('merchant', $merchant);
        $this->view->assign('supplier', $supplier);
        $this->view->assign('agent', $agent);
        $this->view->assign('buyer', $buyer);
        $this->view->assign('deployer', $deployer);

        return $this->view->fetch();
    }
}
