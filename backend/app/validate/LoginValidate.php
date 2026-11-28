<?php

namespace app\validate;

use think\Validate;

class LoginValidate extends Validate
{
    protected $rule = [
        'username' => 'require|max:64',
        'password' => 'require|max:255',
    ];

    protected $message = [
        'username.require' => '账号不能为空',
        'username.max' => '账号不能超过 64 位',
        'password.require' => '密码不能为空',
        'password.max' => '密码不能超过 255 位',
    ];
}
