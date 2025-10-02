<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

/**
 * 供应商奖池数据接口
 */
class Supplierpool extends Backend
{
    /**
     * 获取供应商列表及其奖池统计
     * 返回格式兼容 BootstrapTable：{ total: number, rows: [] }
     */
         protected $noNeedRight = ['*'];
    public function getSuppliers()
    {
        try {
            // 仅允许登录的后台用户访问
            if (!$this->auth || !$this->auth->isLogin()) {
                return json(['total' => 0, 'rows' => []]);
            }

            // 读取分页参数
            $limit = (int)$this->request->post('limit', 20);
            $offset = (int)$this->request->post('offset', 0);

            // 获取供应商用户ID列表
            $adminModel = new \app\admin\model\Admin();
            $supplierIds = $adminModel->getSupplierUserIds();

            // 回退：若系统中未维护供应商分组，但当前用户具备供应商角色，则至少返回自身
            if (empty($supplierIds)) {
                try {
                    if (\app\common\library\PermissionService::isSupplier($this->auth->id)) {
                        $supplierIds = [$this->auth->id];
                    }
                } catch (\Throwable $e) {
                    // 忽略角色判断异常，保持空数组
                }
            }

            if (empty($supplierIds)) {
                return json(['total' => 0, 'rows' => []]);
            }

            // 统计总数
            $total = \app\admin\model\Admin::where('id', 'in', $supplierIds)->count();

            // 查询用户列表（ThinkPHP分页：limit($offset, $limit)）
            $rows = \app\admin\model\Admin::where('id', 'in', $supplierIds)
                ->order('id', 'desc')
                ->limit($offset, $limit)
                ->field('id,username,nickname,mobile,email,createtime')
                ->select();

            // 补充奖池与商品统计
            $data = [];
            foreach ($rows as $row) {
                $id = (int)$row['id'];
                $totalProducts = (int)Db::name('prize')->where('supplier_user_id', $id)->count();
                // 暂无独立奖池表，先以产品数量作为示例统计，可根据业务替换
                $poolCount = $totalProducts;

                $data[] = [
                    'id' => $id,
                    'username' => $row['username'],
                    'nickname' => $row['nickname'],
                    'mobile' => $row['mobile'],
                    'email' => $row['email'],
                    'pool_count' => $poolCount,
                    'total_products' => $totalProducts,
                    'createtime' => (int)$row['createtime'],
                ];
            }

            return json(['total' => $total, 'rows' => $data]);
        } catch (\Throwable $e) {
            // 避免500，返回空数据并附带错误信息，方便调试
            return json(['total' => 0, 'rows' => [], 'msg' => $e->getMessage()]);
        }
    }
}