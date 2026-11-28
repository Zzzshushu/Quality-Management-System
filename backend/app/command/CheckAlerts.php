<?php

namespace app\command;

use app\service\AlertService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use Throwable;

class CheckAlerts extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:alert:check')
            ->setDescription('按运维阈值检查指标并发送告警')
            ->addOption('error-rate', null, Option::VALUE_REQUIRED, '5 分钟接口错误率百分比', 0)
            ->addOption('disk-usage', null, Option::VALUE_REQUIRED, '磁盘使用率百分比', 0)
            ->addOption('slow-queries', null, Option::VALUE_REQUIRED, '慢查询数量', 0)
            ->addOption('health-failures', null, Option::VALUE_REQUIRED, '连续健康检查失败次数', 0)
            ->addOption('fpm-queue', null, Option::VALUE_REQUIRED, 'PHP-FPM 等待队列长度', 0);
    }

    protected function execute(Input $input, Output $output): int
    {
        $metrics = [
            'error_rate' => (float) $input->getOption('error-rate'),
            'disk_usage' => (float) $input->getOption('disk-usage'),
            'slow_queries' => (int) $input->getOption('slow-queries'),
            'health_failures' => (int) $input->getOption('health-failures'),
            'fpm_queue' => (int) $input->getOption('fpm-queue'),
        ];

        try {
            $result = (new AlertService())->checkThresholds($metrics);
        } catch (Throwable $exception) {
            $output->writeln('<error>告警检查失败：' . $exception->getMessage() . '</error>');
            return 1;
        }

        if (!$result['triggered']) {
            $output->writeln('<info>所有指标正常。</info>');
            return 0;
        }
        foreach ($result['alerts'] as $alert) {
            $output->writeln('<comment>' . $alert . '</comment>');
        }
        if ($result['sent']) {
            $output->writeln('<info>告警已发送。</info>');
            return 0;
        }
        $output->writeln('<comment>告警已触发，但未配置 ALERT_WEBHOOK。</comment>');
        return 0;
    }
}
