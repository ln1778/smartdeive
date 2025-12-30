<?php
// app/model/Users.php
namespace app\api\model;

use think\Model;

class UserModel extends Model
{
    // 设置表名
    protected $name = 'users';
    
    // 设置主键
    protected $pk = 'uid';
    
    // 自动写入时间戳
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';
    
    // 设置字段类型
    protected $type = [
        'uid'        => 'integer',
        'status'     => 'integer',
        'gender'     => 'integer',
        'login_count'=> 'integer',
    ];
    
    // 密码加密方法
    public function setPasswordAttr($value)
    {
        // 双重MD5加密，与之前SQL插入的加密方式一致
        return md5(md5($value));
    }
    
    // 验证密码
    public function verifyPassword($password, $hashedPassword)
    {
        return md5(md5($password)) === $hashedPassword;
    }
}