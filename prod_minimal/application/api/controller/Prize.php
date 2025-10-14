<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\UnifiedResponse;
use app\admin\model\Prize as PrizeModel;

/**
 * 奖品接口
 */
class PrizeApi extends Api
{

    // 无需登录的接口
    protected $noNeedLogin = ['list', 'detail', 'random', 'stats', 'bydevice', 'list_fenrun'];
    // 无需鉴权的接口
    protected $noNeedRight = ['list', 'detail', 'random', 'stats', 'bydevice', 'list_fenrun'];

    /**
     * 奖品模型对象
     * @var \app\admin\model\Prize
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new PrizeModel();
    }

    /**
     * 获取奖品列表
     *
     * @ApiTitle    (获取奖品列表)
     * @ApiSummary  (获取所有启用状态的奖品列表)
     * @ApiMethod   (GET)
     * @ApiRoute    (/api/prizeapi/list)
     * @ApiParams   (name="page", type="integer", required=false, description="页码，默认1")
     * @ApiParams   (name="limit", type="integer", required=false, description="每页数量，默认10")
     * @ApiParams   (name="status", type="integer", required=false, description="状态筛选，0=禁用，1=启用")
     * @ApiReturnParams   (name="code", type="integer", required=true, sample="1", description="状态码")
     * @ApiReturnParams   (name="msg", type="string", required=true, sample="获取成功", description="返回消息")
     * @ApiReturnParams   (name="data", type="object", description="返回数据")
     * @ApiReturnParams   (name="data.list", type="array", description="奖品列表")
     * @ApiReturnParams   (name="data.total", type="integer", description="总数量")
     * @ApiReturnParams   (name="data.page", type="integer", description="当前页码")
     * @ApiReturnParams   (name="data.limit", type="integer", description="每页数量")
     * @ApiReturn   ({
         'code': 1,
         'msg': '获取成功',
         'data': {
             'list': [
                 {
                     'id': 1,
                     'supplier': 'Apple官方旗舰店',
                     'prize_name': 'iPhone 15 Pro Max 256GB',
                     'prize_image': '/assets/img/prizes/iphone15.jpg',
                     'status': 1,
                     'status_text': '启用',
                     'sort': 1,
                     'createtime': 1725452400,
                     'updatetime': 1725452400
                 }
             ],
             'total': 16,
             'page': 1,
             'limit': 10
         }
        })
     */
    public function list()
    {
        // 获取请求参数
        $page = $this->request->param('page', 1, 'intval');
        $limit = $this->request->param('limit', 10, 'intval');
        $status = $this->request->param('status', null);

        // 构建查询条件
        $where = [];
        if ($status !== null) {
            $where['status'] = $status;
        }

        // 计算偏移量
        $offset = ($page - 1) * $limit;

        try {
            // 查询总数
            $total = $this->model->where($where)->count();

            // 查询数据
            $list = $this->model
                ->where($where)
                ->order('sort', 'asc')
                ->limit($offset, $limit)
                ->select();

            // 转换为数组并添加状态文本
            $list = collection($list)->toArray();
            foreach ($list as &$item) {
                $item['status_text'] = $item['status'] == 1 ? '启用' : '禁用';
            }

            // 返回数据
            $data = [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'limit' => $limit
            ];

            return UnifiedResponse::success('获取成功', $data);

        } catch (\Exception $e) {
            return UnifiedResponse::error('获取失败：' . $e->getMessage());
        }
    }

    /**
     * 获取奖品列表（分润配置专用）
     *
     * @ApiTitle    (获取奖品列表-分润配置专用)
     * @ApiSummary  (获取所有启用状态的奖品列表，按照正确排序，专用于分润配置)
     * @ApiMethod   (GET)
     * @ApiRoute    (/api/prizeapi/list_fenrun)
     * @ApiParams   (name="page", type="integer", required=false, description="页码，默认1")
     * @ApiParams   (name="limit", type="integer", required=false, description="每页数量，默认10")
     * @ApiParams   (name="status", type="integer", required=false, description="状态筛选，0=禁用，1=启用")
     * @ApiReturnParams   (name="code", type="integer", required=true, sample="1", description="状态码")
     * @ApiReturnParams   (name="msg", type="string", required=true, sample="获取成功", description="返回消息")
     * @ApiReturnParams   (name="data", type="object", description="返回数据")
     * @ApiReturnParams   (name="data.list", type="array", description="奖品列表")
     * @ApiReturnParams   (name="data.total", type="integer", description="总数量")
     * @ApiReturnParams   (name="data.page", type="integer", description="当前页码")
     * @ApiReturnParams   (name="data.limit", type="integer", description="每页数量")
     * @ApiReturn   ({
         'code': 1,
         'msg': '获取成功',
         'data': {
             'list': [
                 {
                     'id': 1,
                     'supplier': 'Apple官方旗舰店',
                     'prize_name': 'iPhone 15 Pro Max 256GB',
                     'prize_image': '/assets/img/prizes/iphone15.jpg',
                     'status': 1,
                     'status_text': '启用',
                     'sort': 1,
                     'createtime': 1725452400,
                     'updatetime': 1725452400
                 }
             ],
             'total': 16,
             'page': 1,
             'limit': 10
         }
        })
     */
    public function list_fenrun()
    {
        // 获取请求参数
        $page = $this->request->param('page', 1, 'intval');
        $limit = $this->request->param('limit', 10, 'intval');
        $status = $this->request->param('status', null);

        // 构建查询条件
        $where = [];
        if ($status !== null) {
            $where['status'] = $status;
        }

        // 计算偏移量
        $offset = ($page - 1) * $limit;

        try {
            // 查询总数
            $total = $this->model->where($where)->count();

            // 查询数据 - 使用与 list 接口相同的正确排序
            $list = $this->model
                ->where($where)
                ->order('sort', 'asc')  // 关键：与 list 接口保持相同的排序
                ->limit($offset, $limit)
                ->select();

            // 转换为数组并添加状态文本
            $list = collection($list)->toArray();
            foreach ($list as &$item) {
                $item['status_text'] = $item['status'] == 1 ? '启用' : '禁用';
            }

            // 返回数据
            $data = [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'limit' => $limit
            ];

            return UnifiedResponse::success('获取成功', $data);

        } catch (\Exception $e) {
            return UnifiedResponse::error('获取失败：' . $e->getMessage());
        }
    }

    /**
     * 获取奖品详情
     *
     * @ApiTitle    (获取奖品详情)
     * @ApiSummary  (根据ID获取单个奖品的详细信息)
     * @ApiMethod   (GET)
     * @ApiRoute    (/api/prizeapi/detail)
     * @ApiParams   (name="id", type="integer", required=true, description="奖品ID")
     * @ApiReturnParams   (name="code", type="integer", required=true, sample="1", description="状态码")
     * @ApiReturnParams   (name="msg", type="string", required=true, sample="获取成功", description="返回消息")
     * @ApiReturnParams   (name="data", type="object", description="奖品详情")
     * @ApiReturn   ({
         'code': 1,
         'msg': '获取成功',
         'data': {
             'id': 1,
             'supplier': 'Apple官方旗舰店',
             'prize_name': 'iPhone 15 Pro Max 256GB',
             'prize_image': '/assets/img/prizes/iphone15.jpg',
             'status': 1,
             'status_text': '启用',
             'sort': 1,
             'createtime': 1725452400,
             'updatetime': 1725452400
         }
        })
     */
    public function detail()
    {
        $id = $this->request->param('id', 0, 'intval');

        if (empty($id)) {
            return UnifiedResponse::error('参数错误：奖品ID不能为空');
        }

        try {
            $prize = $this->model->where('id', $id)->find();

            if (empty($prize)) {
                return UnifiedResponse::error('奖品不存在');
            }

            // 转换为数组并添加状态文本
            $data = $prize->toArray();
            $data['status_text'] = $data['status'] == 1 ? '启用' : '禁用';

            return UnifiedResponse::success('获取成功', $data);

        } catch (\Exception $e) {
            return UnifiedResponse::error('获取失败：' . $e->getMessage());
        }
    }

    /**
     * 随机获取奖品
     *
     * @ApiTitle    (随机获取奖品)
     * @ApiSummary  (随机获取指定数量的启用状态奖品，用于抽奖等场景)
     * @ApiMethod   (GET)
     * @ApiRoute    (/api/prizeapi/random)
     * @ApiParams   (name="num", type="integer", required=false, description="随机获取数量，默认1")
     * @ApiReturnParams   (name="code", type="integer", required=true, sample="1", description="状态码")
     * @ApiReturnParams   (name="msg", type="string", required=true, sample="获取成功", description="返回消息")
     * @ApiReturnParams   (name="data", type="array", description="随机奖品列表")
     * @ApiReturn   ({
         'code': 1,
         'msg': '获取成功',
         'data': [
             {
                 'id': 5,
                 'supplier': '华为商城',
                 'prize_name': '华为MatePad Pro 11英寸平板',
                 'prize_image': '/assets/img/prizes/huawei_pad.jpg',
                 'status': 1,
                 'status_text': '启用',
                 'sort': 5
             }
         ]
        })
     */
    public function random()
    {
        $num = $this->request->param('num', 1, 'intval');

        if ($num <= 0 || $num > 100) {
            return UnifiedResponse::error('参数错误：数量必须在1-100之间');
        }

        try {
            // 只获取启用状态的奖品
            $list = $this->model
                ->where('status', 1)
                ->order('RAND()')
                ->limit($num)
                ->select();

            if (empty($list)) {
                return UnifiedResponse::error('暂无可用奖品');
            }

            // 转换为数组并添加状态文本
            $data = collection($list)->toArray();
            foreach ($data as &$item) {
                $item['status_text'] = '启用';
            }

            return UnifiedResponse::success('获取成功', $data);

        } catch (\Exception $e) {
            return UnifiedResponse::error('获取失败：' . $e->getMessage());
        }
    }

    /**
     * 测试设备绑定情况
     */
    public function testdevice()
    {
        $device_id = $this->request->param('device_id', '');
        
        if (empty($device_id)) {
            return UnifiedResponse::error('设备ID不能为空');
        }

        try {
            // 1. 查找设备
            $device = \app\admin\model\Device::where('device_id', $device_id)->find();
            
            $debug_info = [
                'requested_device_id' => $device_id,
                'device_found' => !empty($device),
                'device_data' => $device ? $device->toArray() : null
            ];
            
            if (!$device) {
                return UnifiedResponse::success();
            }

            // 2. 检查奖品供应商绑定情况
            $supplier_id = $device['jiangpin_gongyingshang_id'];
            $debug_info['supplier_bound'] = !empty($supplier_id);
            $debug_info['supplier_id'] = $supplier_id;
            
            if (!empty($supplier_id)) {
                // 3. 查询该供应商的奖品
                $prizes = $this->model
                    ->where('supplier_user_id', $supplier_id)
                    ->where('status', 1)
                    ->select();
                
                $debug_info['prizes_count'] = count($prizes);
                $debug_info['prizes'] = collection($prizes)->toArray();
            }

            return UnifiedResponse::success('设备信息查询成功', $debug_info);

        } catch (\Exception $e) {
            return UnifiedResponse::error('查询失败：' . $e->getMessage());
        }
    }

    /**
     * 根据设备ID获取对应供应商的奖品
     */
    public function bydevice()
    {
        $device_id = $this->request->param('device_id', '');
        
        if (empty($device_id)) {
            return UnifiedResponse::error('设备ID不能为空');
        }

        try {
            // 1. 根据设备ID查找绑定的奖品供应商
            $device = \think\Db::name('device')->where('device_id', $device_id)->find();
            
            if (!$device) {
                return UnifiedResponse::error('设备不存在');
            }

            // 检查设备是否绑定了奖品供应商
            if (empty($device['jiangpin_gongyingshang_id'])) {
                return UnifiedResponse::error('该设备未绑定奖品供应商，无法获取奖品');
            }

            // 2. 查询该供应商下的所有启用奖品
            $prizes = \think\Db::name('prize')
                ->where('supplier_user_id', $device['jiangpin_gongyingshang_id'])
                ->where('status', 1)
                ->order('sort asc')
                ->select();

            if (empty($prizes)) {
                return UnifiedResponse::error('该设备对应的奖品供应商暂无可用奖品');
            }

            // 添加状态文本
            foreach ($prizes as &$prize) {
                $prize['status_text'] = '启用';
            }

            return UnifiedResponse::success('获取成功', $prizes);

        } catch (\Exception $e) {
            return UnifiedResponse::error('获取失败：' . $e->getMessage());
        }
    }

    /**
     * 获取奖品统计
     *
     * @ApiTitle    (获取奖品统计)
     * @ApiSummary  (获取奖品的统计信息)
     * @ApiMethod   (GET)
     * @ApiRoute    (/api/prizeapi/stats)
     * @ApiReturnParams   (name="code", type="integer", required=true, sample="1", description="状态码")
     * @ApiReturnParams   (name="msg", type="string", required=true, sample="获取成功", description="返回消息")
     * @ApiReturnParams   (name="data", type="object", description="统计数据")
     * @ApiReturn   ({
         'code': 1,
         'msg': '获取成功',
         'data': {
             'total': 16,
             'enabled': 16,
             'disabled': 0,
             'suppliers': 12
         }
        })
     */
    public function stats()
    {
        try {
            $total = $this->model->count();
            $enabled = $this->model->where('status', 1)->count();
            $disabled = $this->model->where('status', 0)->count();
            $suppliers = $this->model->distinct(true)->count('supplier');

            $data = [
                'total' => $total,
                'enabled' => $enabled,
                'disabled' => $disabled,
                'suppliers' => $suppliers
            ];

            return UnifiedResponse::success('获取成功', $data);

        } catch (\Exception $e) {
            return UnifiedResponse::error('获取失败：' . $e->getMessage());
        }
    }
}
