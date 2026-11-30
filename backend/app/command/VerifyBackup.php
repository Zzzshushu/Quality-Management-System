<?php

namespace app\command;

use app\service\BackupVerificationService;
use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;
use Throwable;

class VerifyBackup extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:backup:verify')
            ->setDescription('校验 QMS 数据库压缩备份的结构与初始化数据')
            ->addArgument('file', Argument::REQUIRED, '备份文件路径');
    }

    protected function execute(Input $input, Output $output): int
    {
        try {
            $result = (new BackupVerificationService())->verifyDatabase((string) $input->getArgument('file'));
        } catch (Throwable $exception) {
            $output->writeln('<error>备份校验失败：' . $exception->getMessage() . '</error>');
            return 1;
        }

        foreach ($result['checks'] as $name => $ok) {
            $tag = $ok ? 'info' : 'error';
            $output->writeln(sprintf('<%s>[%s] %s</%s>', $tag, $ok ? 'PASS' : 'FAIL', $name, $tag));
        }
        $output->writeln(sprintf('<info>表数：%d；物理外键：%d</info>', $result['tables'], $result['foreign_keys']));
        $output->writeln(sprintf(
            '<info>binlog 位点：%s:%d</info>',
            $result['binlog_file'] ?? '-',
            $result['binlog_position'] ?? 0
        ));

        if (!$result['ok']) {
            return 1;
        }
        $output->writeln('<info>备份结构校验通过。</info>');
        return 0;
    }
}
