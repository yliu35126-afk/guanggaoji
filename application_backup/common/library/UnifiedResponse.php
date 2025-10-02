<?php

namespace app\common\library;

/**
 * 统一响应格式处理类
 * 确保所有API接口返回格式一致
 */
class UnifiedResponse
{
    // 响应状态码
    const SUCCESS_CODE = 1;
    const ERROR_CODE = 0;
    const PARAM_ERROR_CODE = -1;
    const AUTH_ERROR_CODE = -2;
    
    // 默认消息
    const SUCCESS_MSG = '操作成功';
    const ERROR_MSG = '操作失败';
    const PARAM_ERROR_MSG = '参数错误';
    const AUTH_ERROR_MSG = '权限不足';
    
    /**
     * 成功响应
     * @param mixed $data 返回数据
     * @param string $msg 消息
     * @param int $code 状态码
     * @return \think\Response
     */
    public static function success($data = null, $msg = self::SUCCESS_MSG, $code = self::SUCCESS_CODE)
    {
        return json([
            'code' => $code,
            'msg' => $msg,
            'data' => $data,
            'timestamp' => time()
        ]);
    }
    
    /**
     * 失败响应
     * @param string $msg 错误消息
     * @param int $code 错误码
     * @param mixed $data 错误数据
     * @return \think\Response
     */
    public static function error($msg = self::ERROR_MSG, $code = self::ERROR_CODE, $data = null)
    {
        return json([
            'code' => $code,
            'msg' => $msg,
            'data' => $data,
            'timestamp' => time()
        ]);
    }
    
    /**
     * 参数错误响应
     * @param string $msg 错误消息
     * @param mixed $data 错误数据
     * @return \think\Response
     */
    public static function paramError($msg = self::PARAM_ERROR_MSG, $data = null)
    {
        return self::error($msg, self::PARAM_ERROR_CODE, $data);
    }
    
    /**
     * 权限错误响应
     * @param string $msg 错误消息
     * @param mixed $data 错误数据
     * @return \think\Response
     */
    public static function authError($msg = self::AUTH_ERROR_MSG, $data = null)
    {
        return self::error($msg, self::AUTH_ERROR_CODE, $data);
    }
    
    /**
     * 分页数据响应
     * @param array $list 数据列表
     * @param int $total 总数
     * @param int $page 当前页
     * @param int $limit 每页数量
     * @param string $msg 消息
     * @return \think\Response
     */
    public static function paginate($list, $total, $page = 1, $limit = 10, $msg = self::SUCCESS_MSG)
    {
        $data = [
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => ceil($total / $limit)
        ];
        
        return self::success($data, $msg);
    }
    
    /**
     * 检查响应是否成功
     * @param array $response 响应数据
     * @return bool
     */
    public static function isSuccess($response)
    {
        return isset($response['code']) && $response['code'] == self::SUCCESS_CODE;
    }
}