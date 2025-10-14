<?php

namespace app\api\library;

use think\Cache;
use think\Request;
use think\Response;

/**
 * 微信登录认证中间件
 */
class WechatAuth
{
    /**
     * 处理请求
     *
     * @param Request $request
     * @param \Closure $next
     * @return Response
     */
    public function handle($request, \Closure $next)
    {
        $token = $request->header('Authorization') ?: $request->param('token');
        
        if (!$token) {
            return json(['code' => 401, 'msg' => '缺少token参数', 'time' => time(), 'data' => null]);
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        // 验证token
        $cache_data = Cache::get('user_token_' . $token);
        
        if (!$cache_data || $cache_data['expire_time'] < time()) {
            return json(['code' => 401, 'msg' => 'token无效或已过期', 'time' => time(), 'data' => null]);
        }

        // 将用户信息添加到请求中
        $request->user_id = $cache_data['user_id'];
        $request->openid = $cache_data['openid'];

        return $next($request);
    }
}
