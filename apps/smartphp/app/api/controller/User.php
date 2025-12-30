<?php

namespace app\api\controller;

use app\api\services\UserService;
use app\BaseController;
use think\Request;


class User extends BaseController
{
    protected $service;
    public function __construct(UserService $service)
    {
        $this->service = $service;
    }


    public function getInfo()
    {
       
       $rs = $this->service->profile(); 
         write_json($rs['code']??401, $rs['msg']??'返回参数有误', $rs['data'] ?? []);
    }
  
}
