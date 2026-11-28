<?php

namespace app\command;

use app\service\HealthService;
use think\console\Command;
use think\console\Input;
use think\console\Output;

class ReleaseCheck extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:release:check')
            ->setDescription('检查 QMS 发布环境、数据库结构、存储目录和安全配置');
    }

    protected function execute(Input $input, Output $output): int
    {
        $result = (new HealthService())->inspect();
        foreach ($result['checks'] as $check) {
            $tag = $check['ok'] ? 'info' : 'error';
            $output->writeln(sprintf(
                '<%s>[%s] %s: %s</%s>',
                $tag,
                strtoupper($check['status']),
                $check['name'],
                $check['message'],
                $tag
            ));
        }

        if ($result['status'] !== 'ok') {
            $output->writeln('<error>发布检查未通过，请修复上述问题后重试。</error>');
            return 1;
        }

        $output->writeln('<info>发布检查通过。</info>');
        return 0;
    }
}
