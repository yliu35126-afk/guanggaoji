<?php

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\Db;

class Sqlinit extends Command
{
    protected function configure()
    {
        $this->setName('sql:init')
            ->setDescription('Execute bundled SQL files to create required tables');
    }

    protected function execute(Input $input, Output $output)
    {
        $sqlDir = ROOT_PATH . 'application' . DS . 'common' . DS . 'sql' . DS;
        $files = [
            'finance_ledger.sql',
            'settlement_batch.sql',
            'settlement_batch_item.sql',
            'wallet_account.sql',
            'wallet_ledger.sql',
        ];

        foreach ($files as $file) {
            $path = $sqlDir . $file;
            if (!is_file($path)) {
                $output->writeln("[Skip] SQL file not found: {$file}");
                continue;
            }
            $sql = file_get_contents($path);
            if (!$sql) {
                $output->writeln("[Skip] Empty SQL: {$file}");
                continue;
            }
            try {
                // Split by semicolon to avoid multi-statement issues
                $stmts = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql)));
                foreach ($stmts as $stmt) {
                    if ($stmt) {
                        Db::execute($stmt);
                    }
                }
                $output->writeln("[OK] Executed: {$file}");
            } catch (\Throwable $e) {
                $output->writeln("[Error] {$file}: " . $e->getMessage());
            }
        }

        $output->writeln('[Done] SQL initialization completed.');
    }
}