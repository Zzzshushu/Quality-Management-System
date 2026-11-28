<?php

namespace app\command;

use app\service\ReportExportService;
use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;

class ExportReport extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:report:export')
            ->setDescription('生成异步报表 Excel 文件')
            ->addArgument('fileId', Argument::REQUIRED, '导出任务附件 ID');
    }

    protected function execute(Input $input, Output $output): int
    {
        $fileId = (int) $input->getArgument('fileId');
        if ($fileId <= 0 || !(new ReportExportService())->run($fileId)) {
            $output->writeln('<error>报表导出失败，任务 ID：' . $fileId . '</error>');
            return 1;
        }

        $output->writeln('<info>报表导出完成，任务 ID：' . $fileId . '</info>');
        return 0;
    }
}
