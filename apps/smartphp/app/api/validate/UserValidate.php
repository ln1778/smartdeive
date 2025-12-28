<?php
// app/validate/UserValidate.php
namespace app\api\validate;

use think\Validate;

class UserValidate extends Validate
{
    // 登录验证规则
    protected $rule = [
        'username|用户名' => 'require|max:50',
        'password|密码'  => 'require|min:6|max:32' 
    ];
    
    // 登录场景
    public function sceneLogin()
    {
        return $this->only(['username', 'password']);
    }
    
    // 注册场景
    public function sceneRegister()
    {
        return $this->append('email', 'require|email')
                   ->append('phone', 'require|mobile');
    }
}