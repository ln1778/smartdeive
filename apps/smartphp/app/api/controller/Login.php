<?php

namespace app\api\controller;

use app\api\services\LoginService;
use app\BaseController;

class Login extends BaseController
{
    protected $service;
    public function __construct(LoginService $service)
    {
        $this->service = $service;
    }


    public function Login()
    {
        $rs = $this->service->Login();
         write_json($rs['code']??401, $rs['msg']??'返回参数有误', $rs['data'] ?? []);
    }
    public function Loginout()
    {
        $rs = $this->service->logout(); 
         write_json($rs['code']??401, $rs['msg']??'返回参数有误', $rs['data'] ?? []);
    }
    function refresh()  {
            $rs = $this->service->refresh(); 
         write_json($rs['code']??401, $rs['msg']??'返回参数有误', $rs['data'] ?? []);
    }
}
