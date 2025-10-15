<?php

namespace app\admin\command;

use app\admin\model\AuthRule;
use think\Cache;
use think\console\Command;
use think\console\Input;
use think\console\Output;

class FinanceMenu extends Command
{
    protected function configure()
    {
        $this->setName('menu:finance')
            ->setDescription('Create "财务管理" parent menu and group finance submenus');
    }

    protected function execute(Input $input, Output $output)
    {
        // Create or get parent menu
        $parent = AuthRule::getByName('finance');
        if (!$parent) {
            $parent = AuthRule::create([
                'pid'      => 0,
                'name'     => 'finance',
                'title'    => '财务管理',
                'icon'     => 'fa fa-line-chart',
                'ismenu'   => 1,
                'status'   => 'normal',
                'weigh'    => 999,
                'menutype' => 'addtabs',
            ]);
            $output->writeln('[OK] Created parent menu: 财务管理');
        } else {
            // 强制确保父级图标与展示属性
            AuthRule::update([
                'id'       => $parent['id'],
                'title'    => '财务管理',
                'icon'     => 'fa fa-line-chart',
                'ismenu'   => 1,
                'status'   => 'normal',
                'menutype' => 'addtabs',
                'weigh'    => isset($parent['weigh']) ? $parent['weigh'] : 999,
            ], ['id' => $parent['id']]);
            $output->writeln('[OK] Ensured parent menu: 财务管理 (icon & visible)');
        }

        $parentId = $parent['id'];

        // Candidate children controllers
        $children = [
            ['name' => 'financeledger', 'title' => '资金流水', 'icon' => 'fa fa-list'],
            ['name' => 'settlement',   'title' => '结算管理', 'icon' => 'fa fa-calculator'],
            ['name' => 'withdraw',     'title' => '提现管理', 'icon' => 'fa fa-credit-card'],
            ['name' => 'profitrecord', 'title' => '分润记录', 'icon' => 'fa fa-pie-chart'],
        ];

        foreach ($children as $c) {
            $rule = AuthRule::getByName($c['name']);
            if (!$rule) {
                $output->writeln('[Skip] Child not found: ' . $c['name']);
                continue;
            }
            AuthRule::update([
                'id'      => $rule['id'],
                'pid'     => $parentId,
                'title'   => $c['title'],
                'icon'    => $c['icon'],
                'ismenu'  => 1,
                'status'  => 'normal',
                'weigh'   => 800,
            ], ['id' => $rule['id']]);
            $output->writeln('[OK] Grouped: ' . $c['title']);
        }

        Cache::rm('__menu__');
        $output->writeln('[Done] Finance menu grouped under "财务管理".');
    }
}