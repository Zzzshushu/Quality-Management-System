<?php

namespace app\model;

class User extends BaseModel
{
    protected $name = 'user';
    protected $hidden = ['password'];
}
