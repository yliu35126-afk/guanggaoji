<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use app\common\library\ReportService;
use think\Exception;
use think\Request;

/**
 * 数据报表控制器
 * 提供订单统计、中奖率分析、设备使用情况等报表功能
 */
class Report extends Backend
{
    protected $noNeedLogin = [];
    protected $noNeedRight = [];
    
    public function _initialize()
    {
        parent::_initialize();
    }
    
    /**
     * 订单统计报表
     */
    public function orderStats()
    {
        if ($this->request->isPost()) {
            try {
                $params = $this->request->post();
                $data = ReportService::getOrderStats($params);
                $this->success('获取成功', null, $data);
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    
    /**
     * 中奖率分析报表
     */
    public function prizeAnalysis()
    {
        if ($this->request->isPost()) {
            try {
                $params = $this->request->post();
                $data = ReportService::getPrizeAnalysis($params);
                $this->success('获取成功', null, $data);
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    
    /**
     * 设备使用情况报表
     */
    public function deviceUsage()
    {
        if ($this->request->isPost()) {
            try {
                $params = $this->request->post();
                $data = ReportService::getDeviceUsageStats($params);
                $this->success('获取成功', null, $data);
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    
    /**
     * 分润统计报表
     */
    public function profitStats()
    {
        if ($this->request->isPost()) {
            try {
                $params = $this->request->post();
                $data = ReportService::getProfitStats($params);
                $this->success('获取成功', null, $data);
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    
    /**
     * 业务监控统计报表
     */
    public function monitorStats()
    {
        if ($this->request->isPost()) {
            try {
                $params = $this->request->post();
                $data = ReportService::getMonitorStats($params);
                $this->success('获取成功', null, $data);
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    
    /**
     * 综合数据看板
     */
    public function dashboard()
    {
        if ($this->request->isPost()) {
            try {
                $params = $this->request->post();
                
                // 获取最近7天的数据
                $defaultParams = [
                    'start_date' => date('Y-m-d', strtotime('-7 days')),
                    'end_date' => date('Y-m-d')
                ];
                $params = array_merge($defaultParams, $params);
                
                // 获取各项统计数据
                $orderStats = ReportService::getOrderStats($params);
                $prizeAnalysis = ReportService::getPrizeAnalysis($params);
                $deviceUsage = ReportService::getDeviceUsageStats($params);
                $profitStats = ReportService::getProfitStats($params);
                $monitorStats = ReportService::getMonitorStats($params);
                
                $data = [
                    'order_stats' => $orderStats,
                    'prize_analysis' => $prizeAnalysis,
                    'device_usage' => $deviceUsage,
                    'profit_stats' => $profitStats,
                    'monitor_stats' => $monitorStats,
                    'date_range' => [
                        'start_date' => $params['start_date'],
                        'end_date' => $params['end_date']
                    ]
                ];
                
                $this->success('获取成功', null, $data);
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    
    /**
     * 导出报表数据
     */
    public function export()
    {
        try {
            $type = $this->request->param('type', 'order');
            $params = $this->request->param();
            
            switch ($type) {
                case 'order':
                    $data = ReportService::getOrderStats($params);
                    $filename = '订单统计报表_' . date('YmdHis') . '.csv';
                    break;
                case 'prize':
                    $data = ReportService::getPrizeAnalysis($params);
                    $filename = '中奖率分析报表_' . date('YmdHis') . '.csv';
                    break;
                case 'device':
                    $data = ReportService::getDeviceUsageStats($params);
                    $filename = '设备使用情况报表_' . date('YmdHis') . '.csv';
                    break;
                case 'profit':
                    $data = ReportService::getProfitStats($params);
                    $filename = '分润统计报表_' . date('YmdHis') . '.csv';
                    break;
                case 'monitor':
                    $data = ReportService::getMonitorStats($params);
                    $filename = '业务监控统计报表_' . date('YmdHis') . '.csv';
                    break;
                default:
                    $this->error('不支持的报表类型');
            }
            
            // 生成CSV文件
            $csvData = $this->generateCsvData($data, $type);
            
            // 设置响应头
            header('Content-Type: application/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Pragma: public');
            
            // 输出BOM头，解决中文乱码问题
            echo "\xEF\xBB\xBF";
            echo $csvData;
            exit;
            
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
    
    /**
     * 生成CSV数据
     * @param array $data 报表数据
     * @param string $type 报表类型
     * @return string
     */
    private function generateCsvData($data, $type)
    {
        $csv = '';
        
        switch ($type) {
            case 'order':
                $csv .= "日期,订单数量,订单金额,中奖订单数,中奖金额,中奖率\n";
                if (isset($data['daily_stats'])) {
                    foreach ($data['daily_stats'] as $row) {
                        $prizeRate = $row['order_count'] > 0 ? round($row['prize_count'] / $row['order_count'] * 100, 2) : 0;
                        $csv .= "{$row['date']},{$row['order_count']},{$row['total_amount']},{$row['prize_count']},0,{$prizeRate}%\n";
                    }
                }
                break;
                
            case 'device':
                $csv .= "设备ID,设备名称,位置,订单数量,总金额,最后订单时间\n";
                if (isset($data['device_stats'])) {
                    foreach ($data['device_stats'] as $row) {
                        $lastOrderTime = $row['last_order_time'] ? date('Y-m-d H:i:s', $row['last_order_time']) : '无';
                        $csv .= "{$row['device_id']},{$row['name']},{$row['location']},{$row['order_count']},{$row['total_amount']},{$lastOrderTime}\n";
                    }
                }
                break;
                
            case 'profit':
                $csv .= "角色,分润次数,分润总额\n";
                if (isset($data['profit_by_role'])) {
                    foreach ($data['profit_by_role'] as $row) {
                        $csv .= "{$row['profit_role']},{$row['record_count']},{$row['total_profit']}\n";
                    }
                }
                break;
                
            case 'monitor':
                $csv .= "日期,事件类型,级别,数量\n";
                if (isset($data['daily_monitor'])) {
                    foreach ($data['daily_monitor'] as $row) {
                        $csv .= "{$row['date']},{$row['type']},{$row['level']},{$row['count']}\n";
                    }
                }
                break;
        }
        
        return $csv;
    }
}