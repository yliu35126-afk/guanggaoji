<?php
namespace app\api\middleware;

use app\common\library\Auth;

class AuthCheck
{
    public function handle($request, \Closure $next)
    {
        // 兼容多种头部：token 或 Authorization: Bearer <token>
        $token = $request->header('token');
        if (!$token) {
            $authHeader = $request->header('authorization');
            if ($authHeader && stripos($authHeader, 'bearer ') === 0) {
                $token = substr($authHeader, 7);
            }
        }

        $auth = Auth::instance();
        if (!$token || !$auth->init($token) || !$auth->isLogin()) {
            return json(['code' => 0, 'msg' => '请先登录'], 401);
        }

        return $next($request);
    }
}