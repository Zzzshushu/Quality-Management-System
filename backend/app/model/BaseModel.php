<?php

namespace app\model;

use think\Model;
use think\model\concern\SoftDelete;

abstract class BaseModel extends Model
{
    use SoftDelete;

    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';
    protected $deleteTime = 'deleted_at';
}
