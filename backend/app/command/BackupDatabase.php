<?php

namespace app\command;

use app\service\DatabaseBackupService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use Throwable;

class BackupDatabase extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:database:backup')
            ->setDescription('创建 QMS 数据库压缩全量备份并按保留期清理')
            ->addOption('output', null, Option::VALUE_REQUIRED, '备份目录，默认读取 BACKUP_DIR')
            ->addOption('binary', null, Option::VALUE_REQUIRED, 'mysqldump 可执行文件路径');
    }

    protected function execute(Input $input, Output $output): int
    {
        try {
            $result = (new DatabaseBackupService())->backup(
                $input->getOption('output') ?: null,
                $input->getOption('binary') ?: null
            );
        } catch (Throwable $exception) {
            $output->writeln('<error>数据库备份失败：' . $exception->getMessage() . '</error>');
            return 1;
        }

        $output->writeln(sprintf(
            '<info>数据库备份完成：%s（%s 字节，保留 %d 天，清理 %d 个过期文件）</info>',
            $result['path'],
            number_format($result['size']),
            $result['retention_days'],
            $result['pruned']
        ));
        return 0;
    }
}
