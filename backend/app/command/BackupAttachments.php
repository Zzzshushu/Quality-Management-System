<?php

namespace app\command;

use app\service\AttachmentBackupService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use Throwable;

class BackupAttachments extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:backup:attachments')
            ->setDescription('备份 QMS 附件与导出文件并按保留期清理')
            ->addOption('output', null, Option::VALUE_REQUIRED, '备份目录，默认读取 ATTACHMENT_BACKUP_DIR')
            ->addOption('source', null, Option::VALUE_REQUIRED, '附件源目录，默认读取 ATTACHMENT_SOURCE_DIR');
    }

    protected function execute(Input $input, Output $output): int
    {
        try {
            $result = (new AttachmentBackupService())->backup(
                $input->getOption('output') ?: null,
                $input->getOption('source') ?: null
            );
        } catch (Throwable $exception) {
            $output->writeln('<error>附件备份失败：' . $exception->getMessage() . '</error>');
            return 1;
        }

        $output->writeln(sprintf(
            '<info>附件备份完成：%s（%s 字节，%d 个文件，保留 %d 天，清理 %d 个过期文件）</info>',
            $result['path'],
            number_format($result['size']),
            $result['file_count'],
            $result['retention_days'],
            $result['pruned']
        ));
        return 0;
    }
}
