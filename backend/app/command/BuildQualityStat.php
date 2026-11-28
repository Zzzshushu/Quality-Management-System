<?php

namespace app\command;

use app\service\QualityStatService;
use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;

class BuildQualityStat extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:quality-stat:build')
            ->setDescription('生成品质统计日/周/月快照')
            ->addArgument('date', Argument::OPTIONAL, '统计日期 YYYY-MM-DD，默认昨天');
    }

    protected function execute(Input $input, Output $output): int
    {
        $date = trim((string) $input->getArgument('date'))
            ?: date('Y-m-d', strtotime('-1 day'));
        try {
            $result = (new QualityStatService())->precompute($date);
        } catch (\Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');
            return 1;
        }

        $output->writeln(sprintf(
            '<info>品质统计已生成：%s，日/周/月共 %d 行</info>',
            $result['date'],
            $result['generated_rows']
        ));
        foreach ($result['periods'] as $period) {
            $output->writeln(sprintf(
                '  stat_type=%d, stat_date=%s, range=%s~%s, rows=%d',
                $period['stat_type'],
                $period['stat_date'],
                $period['start_date'],
                $period['end_date'],
                $period['generated_rows']
            ));
        }

        return 0;
    }
}
