<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006~2018 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
use think\facade\Route;
use app\middleware\AuthToken;
 
Route::group('api',function(){
  
    // ...
})->namespace('app\api\controller')->middleware(AuthToken::class);
Route::group('admin',function(){
   
    // ...
})->namespace('app\admin\controller')->middleware(AuthToken::class);
 