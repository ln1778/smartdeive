<?php
// app/controller/UserController.php
namespace app\api\controller;

use app\BaseController;
use think\facade\Request;

class UserController extends BaseController
{
    /**
     * 获取当前用户信息
     */
    public function profile()
    {
        $userInfo = Request::userInfo;
        
        // 从数据库获取完整用户信息
        $user = $this->getUserById($userInfo['uid'] ?? 0);
        
        if (!$user) {
            return json(['code' => 404, 'msg' => '用户不存在']);
        }
        
        return json([
            'code' => 200,
            'msg'  => '获取成功',
            'data' => $user
        ]);
    }
    
    /**
     * 更新用户信息
     */
    public function updateProfile()
    {
        $userInfo = Request::userInfo;
        $userId = $userInfo['uid'] ?? 0;
        
        // 获取更新数据
        $data = Request::only(['nickname', 'email', 'avatar']);
        
        // 验证数据
        $validate = Validate::rule([
            'nickname|昵称' => 'max:20',
            'email|邮箱'    => 'email',
            'avatar|头像'   => 'url',
        ]);
        
        if (!$validate->check($data)) {
            return json(['code' => 400, 'msg' => $validate->getError()]);
        }
        
        // 更新用户信息（这里需要连接数据库）
        $result = $this->updateUser($userId, $data);
        
        if (!$result) {
            return json(['code' => 500, 'msg' => '更新失败']);
        }
        
        return json(['code' => 200, 'msg' => '更新成功']);
    }
    
    /**
     * 修改密码
     */
    public function changePassword()
    {
        $userInfo = Request::userInfo;
        $userId = $userInfo['uid'] ?? 0;
        
        $validate = Validate::rule([
            'old_password|原密码' => 'require|min:6',
            'new_password|新密码' => 'require|min:6|different:old_password',
            'confirm_password|确认密码' => 'require|confirm:new_password',
        ]);
        
        if (!$validate->check(Request::post())) {
            return json(['code' => 400, 'msg' => $validate->getError()]);
        }
        
        $oldPassword = Request::param('old_password');
        $newPassword = Request::param('new_password');
        
        // 验证原密码
        if (!$this->verifyPassword($userId, $oldPassword)) {
            return json(['code' => 400, 'msg' => '原密码错误']);
        }
        
        // 更新密码
        $result = $this->updatePassword($userId, $newPassword);
        
        if (!$result) {
            return json(['code' => 500, 'msg' => '密码修改失败']);
        }
        
        // 强制退出所有设备（将所有Token加入黑名单）
        $this->revokeAllUserTokens($userId);
        
        return json(['code' => 200, 'msg' => '密码修改成功，请重新登录']);
    }
    
    /**
     * 获取用户列表（需要管理员权限）
     */
    public function list()
    {
        $userInfo = Request::userInfo;
        
        // 检查权限
        if ($userInfo['role'] !== 'admin') {
            return json(['code' => 403, 'msg' => '没有权限访问']);
        }
        
        $page = Request::param('page', 1);
        $limit = Request::param('limit', 20);
        
        // 获取用户列表（这里需要连接数据库）
        $users = $this->getUserList($page, $limit);
        
        return json([
            'code' => 200,
            'msg'  => '获取成功',
            'data' => [
                'list'  => $users,
                'total' => $this->getUserCount(),
                'page'  => $page,
                'limit' => $limit
            ]
        ]);
    }
    
    // 以下为模拟方法，实际应该连接数据库
    
    protected function getUserById($id)
    {
        // 模拟数据
        return [
            'id'       => 1,
            'username' => 'admin',
            'nickname' => '管理员',
            'email'    => 'admin@example.com',
            'avatar'   => 'https://example.com/avatar.jpg',
            'role'     => 'admin',
            'create_time' => '2023-01-01 00:00:00',
        ];
    }
    
    protected function updateUser($id, $data)
    {
        // 模拟更新成功
        return true;
    }
    
    protected function verifyPassword($userId, $password)
    {
        // 模拟验证成功
        return true;
    }
    
    protected function updatePassword($userId, $password)
    {
        // 模拟更新成功
        return true;
    }
    
    protected function revokeAllUserTokens($userId)
    {
        // 实现将所有用户的Token加入黑名单的逻辑
        return true;
    }
    
    protected function getUserList($page, $limit)
    {
        // 模拟用户列表
        return [
            [
                'id'       => 1,
                'username' => 'admin',
                'nickname' => '管理员',
                'email'    => 'admin@example.com',
                'role'     => 'admin',
            ],
            [
                'id'       => 2,
                'username' => 'user',
                'nickname' => '普通用户',
                'email'    => 'user@example.com',
                'role'     => 'user',
            ]
        ];
    }
    
    protected function getUserCount()
    {
        return 2;
    }
}