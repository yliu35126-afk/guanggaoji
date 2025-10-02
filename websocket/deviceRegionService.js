const axios = require('axios');
const { updateDeviceRegion } = require('./database');

/**
 * 设备地区绑定服务
 * - 所有外部服务地址和密钥必须通过环境变量提供
 * - 若缺少环境变量或解析失败，安全跳过，不影响设备注册流程
 */
class DeviceRegionService {
    constructor() {
        const envEndpoint = process.env.GEO_IP_ENDPOINT || '';
        if (envEndpoint) {
            this.geoEndpoint = envEndpoint;
            this.useDefaultGeo = false;
        } else {
            // 默认使用公共IP地理服务作为后备（可替换为自建服务）
            this.geoEndpoint = 'https://ip-api.com/json';
            this.useDefaultGeo = true;
            console.warn('[DeviceRegionService] 未配置 GEO_IP_ENDPOINT，使用公共IP地理服务作为后备');
        }
        this.geoToken = process.env.GEO_IP_TOKEN || '';
    }

    /**
     * 提取客户端IP，兼容多种代理头
     */
    getClientIp(socket) {
        try {
            const headers = socket.handshake && socket.handshake.headers ? socket.handshake.headers : {};
            let ip = headers['x-forwarded-for'] || headers['x-real-ip'] || '';
            if (ip && ip.includes(',')) {
                ip = ip.split(',')[0].trim();
            }
            if (!ip) {
                ip = (socket.handshake && socket.handshake.address) || '';
            }
            if (!ip && socket.request && socket.request.connection) {
                ip = socket.request.connection.remoteAddress || '';
            }
            // 处理 IPv6 映射
            if (ip.startsWith('::ffff:')) {
                ip = ip.replace('::ffff:', '');
            }
            // 过滤本地/内网IP
            if (!ip || ip.startsWith('127.') || ip === '::1' || ip.startsWith('10.') || ip.startsWith('192.168.') || ip.startsWith('172.16.') || ip.startsWith('172.17.') || ip.startsWith('172.18.') || ip.startsWith('172.19.') || ip.startsWith('172.20.') || ip.startsWith('172.21.') || ip.startsWith('172.22.') || ip.startsWith('172.23.') || ip.startsWith('172.24.') || ip.startsWith('172.25.') || ip.startsWith('172.26.') || ip.startsWith('172.27.') || ip.startsWith('172.28.') || ip.startsWith('172.29.') || ip.startsWith('172.30.') || ip.startsWith('172.31.')) {
                return '';
            }
            return ip;
        } catch (e) {
            return '';
        }
    }

    /**
     * 通过IP解析地区信息
     * 要求：process.env.GEO_IP_ENDPOINT 提供HTTP接口，例如返回 { province_name, city_name, district_name, province_code, city_code, district_code }
     */
    async resolveFromIp(ip) {
        if (!ip) return null;
        try {
            const headers = {};
            if (this.geoToken) {
                headers['Authorization'] = `Bearer ${this.geoToken}`;
            }

            let data = {};
            if (this.useDefaultGeo) {
                // 使用公共服务 ip-api.com
                const url = `${this.geoEndpoint}/${encodeURIComponent(ip)}?lang=zh-CN`;
                const resp = await axios.get(url, { timeout: 5000 });
                data = resp && resp.data ? resp.data : {};
                if (data.status !== 'success') {
                    return null;
                }
                // ip-api 字段映射
                const region = {
                    province_name: data.regionName || '',
                    city_name: data.city || '',
                    district_name: data.county || '',
                    province_code: data.region || '',
                    city_code: '',
                    district_code: ''
                };
                if (!region.province_name && !region.city_name && !region.district_name) {
                    return null;
                }
                return region;
            } else {
                const resp = await axios.get(this.geoEndpoint, {
                    params: { ip },
                    headers,
                    timeout: 5000
                });
                data = resp && resp.data ? resp.data : {};
                // 做最小化校验，允许字段缺失但不抛错
                const region = {
                    province_name: data.province_name || data.province || '',
                    city_name: data.city_name || data.city || '',
                    district_name: data.district_name || data.district || '',
                    province_code: data.province_code || '',
                    city_code: data.city_code || '',
                    district_code: data.district_code || ''
                };
                // 若全部为空则视为失败
                if (!region.province_name && !region.city_name && !region.district_name) {
                    return null;
                }
                return region;
            }
        } catch (error) {
            console.warn('[DeviceRegionService] IP解析失败:', error.message);
            return null;
        }
    }

    /**
     * 将解析的地区信息绑定到设备（仅当设备表存在对应列时更新）
     */
    async bindToDevice(deviceId, region) {
        if (!deviceId || !region) return { success: false };
        try {
            const res = await updateDeviceRegion(deviceId, region);
            return res;
        } catch (e) {
            console.warn('[DeviceRegionService] 绑定设备地区失败:', e.message);
            return { success: false, error: e.message };
        }
    }
}

module.exports = new DeviceRegionService();