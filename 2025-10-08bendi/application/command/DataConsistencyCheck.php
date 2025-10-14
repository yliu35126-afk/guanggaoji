<?php

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use app\common\library\DataConsistencyService;

/**
 * 数据一致性检查定时任务
 */
class DataConsistencyCheck extends Command
{
    protected function configure()
    {
        $this->setName('data:consistency:check')
            ->setDescription('检查奖品与分润配置的数据一致性');
    }

    protected function execute(Input $input, Output $output)
    {
        $output->writeln('开始执行数据一致性检查...');
        
        try {
            // 执行定期检查
            DataConsistencyService::scheduledCheck();
            
            $output->writeln('数据一致性检查完成');
            
        } catch (\Exception $e) {
            $output->writeln('数据一致性检查失败: ' . $e->getMessage());
        }
    }
}