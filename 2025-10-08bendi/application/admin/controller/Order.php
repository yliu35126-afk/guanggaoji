<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\exception\ValidateException;
use think\exception\PDOException;
use Exception;
use app\common\library\OrderService;

/**
 * 订单管理管理
 *
 * @icon fa fa-circle-o
 */
class Order extends Backend
{

    /**
     * Order模型对象
     * @var \app\admin\model\Order
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Order;
        $this->view->assign("orderStatusList", $this->model->getOrderStatusList());
        $this->view->assign("payStatusList", $this->model->getPayStatusList());
        $this->view->assign("verificationStatusList", $this->model->getVerificationStatusList());
    }



    /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除非需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */


    /**
     * 查看
     */
    public function index()
    {
        //当前是否为关联查询
        $this->relationSearch = true;
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            //如果发送的来源是Selectpage，则转发到Selectpage
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();

                // 设备权限过滤：仅允许查看与当前用户相关设备的订单
                $orderService = new \app\common\library\OrderService();
                $currentUserId = $orderService->getCurrentUserId();

                $query = $this->model->with(['prize']);
                // 应用基础 where
                $query->where($where);
                // 应用设备权限过滤
                $orderService->applyDevicePermissionFilter($query, $currentUserId);

                $list = $query->order($sort, $order)->paginate($limit);

                foreach ($list as $row) {
                    $row->getRelation('prize')->visible(['id','prize_name']);
                }

                $result = array("total" => $list->total(), "rows" => $list->items());
                return json($result);
            } catch (\Throwable $e) {
                // 捕获异常，避免返回非JSON导致前端出现“未知的数据格式”
                error_log('[Order.index] Exception: ' . $e->getMessage());
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 添加订单
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                $params = $this->preExcludeFields($params);

                if ($this->dataLimit && $this->dataLimitFieldAutoFill) {
                    $params[$this->dataLimitField] = $this->auth->id;
                }
                $result = false;
                $this->model->startTrans();
                try {
                    //是否采用模型验证
                    if ($this->modelValidate) {
                        $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                        $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.add' : $name) : $this->modelValidate;
                        $this->model->validateFailException(true)->validate($validate);
                    }
                    
                    // 自动生成核销码
                    if (empty($params['verification_code'])) {
                        $params['verification_code'] = \app\admin\model\Order::generateVerificationCode();
                    }
                    
                    $result = $this->model->allowField(true)->save($params);
                    $this->model->commit();
                } catch (ValidateException $e) {
                    $this->model->rollback();
                    $this->error($e->getMessage());
                } catch (PDOException $e) {
                    $this->model->rollback();
                    $this->error($e->getMessage());
                } catch (Exception $e) {
                    $this->model->rollback();
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success();
                } else {
                    $this->error(__('No rows were inserted'));
                }
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
        return $this->view->fetch();
    }

    /**
     * 生成核销码
     */
    public function generateCode()
    {
        $ids = $this->request->param("ids");
        if (!$ids) {
            return json(['code' => 0, 'msg' => '请选择要生成核销码的订单']);
        }
        
        $ids = explode(',', $ids);
        $successCount = 0;
        
        foreach ($ids as $id) {
            $order = $this->model->get($id);
            if (!$order) {
                continue;
            }
            
            // 只有已支付且未核销的订单才能生成核销码
            if ($order->pay_status == 'paid' && empty($order->verification_code)) {
                $verificationCode = \app\admin\model\Order::generateVerificationCode();
                $order->verification_code = $verificationCode;
                
                // 生成核销码二维码图片
                $qrcodeUrl = $this->generateVerificationQrcode($verificationCode);
                $order->verification_qrcode = $qrcodeUrl;
                
                $order->save();
                $successCount++;
            }
        }
        
        return json(['code' => 1, 'msg' => "成功为 {$successCount} 个订单生成核销码"]);
    }
    
    /**
     * 生成核销码二维码
     */
    private function generateVerificationQrcode($verificationCode)
    {
        try {
            // 使用和设备二维码相同的API接口生成核销码二维码
            $url = request()->domain() . '/api/qrcode/generate';
            $data = [
                'device_code' => $verificationCode, // 将核销码作为device_code传递
                'page' => 'pages/verification/index', // 核销页面
                'type' => 'verification' // 标识这是核销码类型
            ];
            
            $result = $this->curlPost($url, $data);
            if ($result && isset($result['data']['qrcode_url'])) {
                return $result['data']['qrcode_url'];
            }
            
            return '';
        } catch (\Exception $e) {
            \think\Log::error('生成核销码二维码失败: ' . $e->getMessage());
            return '';
        }
    }
    
    /**
     * CURL POST请求
     */
    private function curlPost($url, $data)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        $result = curl_exec($ch);
        curl_close($ch);
        
        return json_decode($result, true);
    }

    /**
     * 核销
     */
    public function verify()
    {
        $id = $this->request->param("id");
        $verificationCode = $this->request->param("verification_code");
        
        if (!$id && !$verificationCode) {
            return json(['code' => 0, 'msg' => '参数错误']);
        }
        
        // 如果提供了核销码，则通过核销码查找订单
        if ($verificationCode) {
            $order = $this->model->where('verification_code', $verificationCode)->find();
        } else {
            $order = $this->model->get($id);
        }
        
        if (!$order) {
            return json(['code' => 0, 'msg' => '订单不存在或核销码无效']);
        }
        
        if ($order->verification_status == 1) {
            return json(['code' => 0, 'msg' => '该订单已经核销过了']);
        }
        
        if (empty($order->verification_code)) {
            return json(['code' => 0, 'msg' => '该订单还没有核销码']);
        }
        
        $order->verification_status = 1;
        $order->verification_time = time();
        $order->save();
        
        return json(['code' => 1, 'msg' => '核销成功']);
    }

    /**
     * 取消核销
     */
    public function unverify()
    {
        $id = $this->request->param("id");
        $order = $this->model->get($id);
        
        if (!$order) {
            return json(['code' => 0, 'msg' => '订单不存在']);
        }
        
        if ($order->verification_status == 0) {
            return json(['code' => 0, 'msg' => '该订单未核销']);
        }
        
        $order->verification_status = 0;
        $order->verification_time = null;
        $order->save();
        
        return json(['code' => 1, 'msg' => '取消核销成功']);
    }

    /**
     * 核销页面
     */
    public function verification()
    {
        return $this->view->fetch();
    }

    /**
     * 核销统计
     */
    public function verificationStats()
    {
        if ($this->request->isAjax()) {
            $startDate = $this->request->param('start_date', date('Y-m-d', strtotime('-30 days')));
            $endDate = $this->request->param('end_date', date('Y-m-d'));
            
            try {
                // 统计总订单数
                $totalOrders = $this->model
                    ->where('createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')])
                    ->count();
                
                // 统计已核销订单数
                $verifiedOrders = $this->model
                    ->where('createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')])
                    ->where('verification_status', 1)
                    ->count();
                
                // 统计未核销订单数
                $unverifiedOrders = $totalOrders - $verifiedOrders;
                
                // 计算核销率
                $verificationRate = $totalOrders > 0 ? round(($verifiedOrders / $totalOrders) * 100, 2) : 0;
                
                // 按日统计核销数据
                $dailyStats = [];
                $currentDate = strtotime($startDate);
                $endTimestamp = strtotime($endDate);
                
                while ($currentDate <= $endTimestamp) {
                    $dateStr = date('Y-m-d', $currentDate);
                    $dayStart = $currentDate;
                    $dayEnd = $currentDate + 86399; // 23:59:59
                    
                    $dayTotal = $this->model
                        ->where('createtime', 'between', [$dayStart, $dayEnd])
                        ->count();
                    
                    $dayVerified = $this->model
                        ->where('createtime', 'between', [$dayStart, $dayEnd])
                        ->where('verification_status', 1)
                        ->count();
                    
                    $dailyStats[] = [
                        'date' => $dateStr,
                        'total' => $dayTotal,
                        'verified' => $dayVerified,
                        'rate' => $dayTotal > 0 ? round(($dayVerified / $dayTotal) * 100, 2) : 0
                    ];
                    
                    $currentDate += 86400; // 下一天
                }
                
                return json([
                    'code' => 1,
                    'msg' => '获取统计数据成功',
                    'data' => [
                        'total_orders' => $totalOrders,
                        'verified_orders' => $verifiedOrders,
                        'unverified_orders' => $unverifiedOrders,
                        'verification_rate' => $verificationRate,
                        'daily_stats' => $dailyStats
                    ]
                ]);
            } catch (\Exception $e) {
                return json(['code' => 0, 'msg' => '获取统计数据失败：' . $e->getMessage(), 'data' => null]);
            }
        }
        
        return $this->view->fetch();
    }

    /**
     * 核销记录
     */
    public function verificationRecords()
    {
        if ($this->request->isAjax()) {
            $page = $this->request->param('page', 1);
            $limit = $this->request->param('limit', 10);
            $startDate = $this->request->param('start_date', '');
            $endDate = $this->request->param('end_date', '');
            
            try {
                $where = ['verification_status' => 1];
                
                if ($startDate && $endDate) {
                    $where['createtime'] = ['between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
                }
                
                $records = $this->model
                    ->with(['prize'])
                    ->where($where)
                    ->order('verification_time desc')
                    ->paginate($limit, false, ['page' => $page]);
                
                $list = [];
                foreach ($records as $record) {
                    $list[] = [
                        'id' => $record->id,
                        'order_no' => $record->order_no,
                        'verification_code' => $record->verification_code,
                        'prize_name' => $record->prize ? $record->prize->name : '未知奖品',
                        'verification_time' => date('Y-m-d H:i:s', $record->verification_time),
                        'user_nickname' => $record->user_nickname ?: '匿名用户'
                    ];
                }
                
                return json([
                    'code' => 1,
                    'msg' => '获取记录成功',
                    'data' => [
                        'list' => $list,
                        'total' => $records->total(),
                        'page' => $page,
                        'limit' => $limit
                    ]
                ]);
            } catch (\Exception $e) {
                return json(['code' => 0, 'msg' => '获取记录失败：' . $e->getMessage(), 'data' => null]);
            }
        }
        
        return $this->view->fetch();
    }

}
