<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use app\common\library\RealtimeMonitorService;
use app\common\service\BusinessMonitorService;
use think\Exception;
use think\Request;

/**
 * 实时监控控制器
 * 提供WebSocket连接状态、设备在线状态、系统性能监控等功能
 */
class Monitor extends Backend
{
    protected $noNeedLogin = [];
    protected $noNeedRight = [];
    
    public function _initialize()
    {
        parent::_initialize();
    }
    
    /**
     * 实时监控主页面
     */
    public function index()
    {
        return $this->view->fetch();
    }
    
    /**
     * 获取实时监控数据
     */
    public function realtime()
    {
        try {
            $data = RealtimeMonitorService::getRealtimeData();
            $this->success('获取成功', null, $data);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 获取WebSocket连接状态
     */
    public function websocket()
    {
        try {
            $data = RealtimeMonitorService::getWebSocketStatus();
            $this->success('获取成功', null, $data);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 获取设备在线状态
     */
    public function devices()
    {
        try {
            $data = RealtimeMonitorService::getDeviceStatus();
            $this->success('获取成功', null, $data);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 获取系统性能数据
     */
    public function performance()
    {
        try {
            $data = RealtimeMonitorService::getSystemPerformance();
            $this->success('获取成功', null, $data);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 获取业务告警信息
     */
    public function alerts()
    {
        try {
            $data = RealtimeMonitorService::getBusinessAlerts();
            $this->success('获取成功', null, $data);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 业务监控日志列表
     */
    public function logs()
    {
        if ($this->request->isPost()) {
            $page = $this->request->post('page', 1);
            $limit = $this->request->post('limit', 20);
            $type = $this->request->post('type', '');
            $level = $this->request->post('level', '');
            $deviceId = $this->request->post('device_id', '');
            $startTime = $this->request->post('start_time', '');
            $endTime = $this->request->post('end_time', '');
            
            try {
                $where = [];
                
                if ($type) {
                    $where[] = ['type', '=', $type];
                }
                
                if ($level) {
                    $where[] = ['level', '=', $level];
                }
                
                if ($deviceId) {
                    $where[] = ['device_id', '=', $deviceId];
                }
                
                if ($startTime) {
                    $where[] = ['createtime', '>=', strtotime($startTime)];
                }
                
                if ($endTime) {
                    $where[] = ['createtime', '<=', strtotime($endTime . ' 23:59:59')];
                }
                
                $total = \think\Db::name('business_monitor_log')->where($where)->count();
                
                $logs = \think\Db::name('business_monitor_log')
                    ->where($where)
                    ->order('createtime DESC')
                    ->page($page, $limit)
                    ->select();
                
                // 格式化时间
                foreach ($logs as &$log) {
                    $log['createtime_formatted'] = date('Y-m-d H:i:s', $log['createtime']);
                    $log['handle_time_formatted'] = $log['handle_time'] ? date('Y-m-d H:i:s', $log['handle_time']) : '';
                }
                
                $this->success('获取成功', null, [
                    'total' => $total,
                    'rows' => $logs,
                    'page' => $page,
                    'limit' => $limit
                ]);
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    
    /**
     * 处理监控告警
     */
    public function handleAlert()
    {
        if ($this->request->isPost()) {
            $id = $this->request->post('id');
            $handleRemark = $this->request->post('handle_remark', '');
            
            if (!$id) {
                $this->error('参数错误');
            }
            
            try {
                $result = \think\Db::name('business_monitor_log')
                    ->where('id', $id)
                    ->update([
                        'status' => 1, // 已处理
                        'handle_remark' => $handleRemark,
                        'handle_time' => time()
                    ]);
                
                if ($result) {
                    // 清除缓存
                    RealtimeMonitorService::clearCache();
                    $this->success('处理成功');
                } else {
                    $this->error('处理失败');
                }
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        $this->error('请求方式错误');
    }
    
    /**
     * 批量处理告警
     */
    public function batchHandle()
    {
        if ($this->request->isPost()) {
            $ids = $this->request->post('ids', []);
            $handleRemark = $this->request->post('handle_remark', '批量处理');
            
            if (empty($ids) || !is_array($ids)) {
                $this->error('参数错误');
            }
            
            try {
                $result = \think\Db::name('business_monitor_log')
                    ->where('id', 'in', $ids)
                    ->update([
                        'status' => 1, // 已处理
                        'handle_remark' => $handleRemark,
                        'handle_time' => time()
                    ]);
                
                if ($result) {
                    // 清除缓存
                    RealtimeMonitorService::clearCache();
                    $this->success('批量处理成功，共处理 ' . $result . ' 条记录');
                } else {
                    $this->error('处理失败');
                }
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        $this->error('请求方式错误');
    }
    
    /**
     * 清除监控缓存
     */
    public function clearCache()
    {
        try {
            $type = $this->request->param('type', '');
            RealtimeMonitorService::clearCache($type);
            $this->success('缓存清除成功');
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 手动触发监控检查
     */
    public function triggerCheck()
    {
        try {
            $type = $this->request->param('type', 'all');
            
            switch ($type) {
                case 'device':
                    BusinessMonitorService::checkDeviceOffline();
                    break;
                case 'lottery':
                    BusinessMonitorService::checkLotteryTimeout();
                    break;
                case 'verification':
                    BusinessMonitorService::checkVerificationOverdue();
                    break;
                case 'all':
                default:
                    BusinessMonitorService::runFullMonitoring();
                    break;
            }
            
            $this->success('监控检查已触发');
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 获取监控统计数据
     */
    public function stats()
    {
        try {
            $startDate = $this->request->param('start_date', date('Y-m-d', strtotime('-7 days')));
            $endDate = $this->request->param('end_date', date('Y-m-d'));
            
            $where = [];
            $where[] = ['createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
            
            // 按类型统计
            $typeStats = \think\Db::name('business_monitor_log')
                ->field('type, COUNT(*) as count')
                ->where($where)
                ->group('type')
                ->select();
            
            // 按级别统计
            $levelStats = \think\Db::name('business_monitor_log')
                ->field('level, COUNT(*) as count')
                ->where($where)
                ->group('level')
                ->select();
            
            // 按日期统计
            $dailyStats = \think\Db::name('business_monitor_log')
                ->field('DATE(FROM_UNIXTIME(createtime)) as date, COUNT(*) as count')
                ->where($where)
                ->group('DATE(FROM_UNIXTIME(createtime))')
                ->order('date ASC')
                ->select();
            
            // 处理状态统计
            $statusStats = \think\Db::name('business_monitor_log')
                ->field('status, COUNT(*) as count')
                ->where($where)
                ->group('status')
                ->select();
            
            $data = [
                'type_stats' => $typeStats,
                'level_stats' => $levelStats,
                'daily_stats' => $dailyStats,
                'status_stats' => $statusStats,
                'date_range' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ]
            ];
            
            $this->success('获取成功', null, $data);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
}