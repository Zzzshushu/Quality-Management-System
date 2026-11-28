<?php

namespace app\command;

use app\service\AlertService;
use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;
use Throwable;

class SendAlert extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:alert:send')
            ->setDescription('向企业微信/飞书机器人发送 QMS 运维告警')
            ->addArgument('message', Argument::REQUIRED, '告警内容')
            ->addArgument('title', Argument::OPTIONAL, '告警标题');
    }

    protected function execute(Input $input, Output $output): int
    {
        try {
            $result = (new AlertService())->send(
                (string) ($input->getArgument('title') ?: '运维告警'),
                (string) $input->getArgument('message')
            );
        } catch (Throwable $exception) {
            $output->writeln('<error>告警发送失败：' . $exception->getMessage() . '</error>');
            return 1;
        }

        if (!$result['sent']) {
            $output->writeln('<comment>未配置 ALERT_WEBHOOK，告警未发送。</comment>');
            return 0;
        }

        $output->writeln('<info>告警发送成功。</info>');
        return 0;
    }
}
