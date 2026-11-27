<?php

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

class CreateAdmin extends Command
{
    protected function configure(): void
    {
        $this->setName('qms:create-admin')
            ->setDescription('创建 QMS 管理员账号')
            ->addArgument('username', Argument::REQUIRED, '登录账号')
            ->addArgument('realName', Argument::REQUIRED, '姓名')
            ->addOption('password', null, Option::VALUE_REQUIRED, '初始密码');
    }

    protected function execute(Input $input, Output $output): int
    {
        $username = trim((string) $input->getArgument('username'));
        $realName = trim((string) $input->getArgument('realName'));
        $password = (string) $input->getOption('password');

        if (strlen($password) < 10) {
            $output->writeln('<error>初始密码至少 10 位</error>');
            return 1;
        }
        if (Db::name('user')->where('username', $username)->find()) {
            $output->writeln('<error>账号已存在</error>');
            return 1;
        }

        $adminRole = Db::name('role')->where('role_code', 'admin')->find();
        if (!$adminRole) {
            $output->writeln('<error>请先执行 database/seed.sql</error>');
            return 1;
        }

        $userId = Db::name('user')->insertGetId([
            'username' => $username,
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'real_name' => $realName,
            'status' => 1,
        ]);

        Db::name('user_role')->insert([
            'user_id' => $userId,
            'role_id' => (int) $adminRole['id'],
        ]);

        $output->writeln("<info>管理员已创建，用户 ID：{$userId}</info>");
        return 0;
    }
}

