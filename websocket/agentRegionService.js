const { pool } = require('./database');

/**
 * 代理地区关联服务 (Node.js版本)
 * 负责根据地区信息自动匹配对应的代理，实现代理管理与设备管理的分离
 */

/**
 * 根据设备地区信息获取对应的代理用户
 * @param {string} deviceId 设备ID
 * @returns {Object} 返回各级代理的用户ID映射
 */
async function getAgentsByDeviceRegion(deviceId) {
    const connection = await pool.getConnection();
    try {
        // 获取设备地区信息
        const [deviceRows] = await connection.execute(`
            SELECT province_code, city_code, district_code, province_name, city_name, district_name
            FROM fa_device WHERE device_id = ?
        `, [deviceId]);
        
        if (deviceRows.length === 0) {
            console.error(`设备不存在: ${deviceId}`);
            return {};
        }
        
        const device = deviceRows[0];
        return await getAgentsByRegionCodes(
            device.province_code,
            device.city_code,
            device.district_code
        );
        
    } catch (error) {
        console.error('获取设备代理失败:', error);
        return {};
    } finally {
        connection.release();
    }
}

/**
 * 根据地区代码获取对应的代理用户
 * @param {string} provinceCode 省份代码
 * @param {string} cityCode 城市代码
 * @param {string} districtCode 区县代码
 * @returns {Object} 返回各级代理的用户ID映射
 */
async function getAgentsByRegionCodes(provinceCode, cityCode, districtCode) {
    const agents = {};
    
    try {
        // 1. 查找区县代理
        if (districtCode) {
            const districtAgent = await findAgentByRegion(districtCode, 'district');
            if (districtAgent) {
                agents.quxian_daili = districtAgent.admin_id;
            }
        }
        
        // 2. 查找市代理
        if (cityCode) {
            const cityAgent = await findAgentByRegion(cityCode, 'city');
            if (cityAgent) {
                agents.shi_daili = cityAgent.admin_id;
            }
        }
        
        // 3. 查找省代理
        if (provinceCode) {
            const provinceAgent = await findAgentByRegion(provinceCode, 'province');
            if (provinceAgent) {
                agents.sheng_daili = provinceAgent.admin_id;
            }
        }
        
        console.log(`🗺️ 地区代理匹配结果:`, {
            province_code: provinceCode,
            city_code: cityCode,
            district_code: districtCode,
            agents: agents
        });
        
        return agents;
        
    } catch (error) {
        console.error('根据地区代码获取代理失败:', error);
        return {};
    }
}

/**
 * 根据地区代码和代理类型查找代理
 * @param {string} regionCode 地区代码
 * @param {string} agentType 代理类型 (province/city/district)
 * @returns {Object|null} 代理信息
 */
async function findAgentByRegion(regionCode, agentType) {
    const connection = await pool.getConnection();
    try {
        let whereClause = '';
        let params = [regionCode];
        
        switch (agentType) {
            case 'province':
                whereClause = 'province_code = ? AND agent_type = "province"';
                break;
            case 'city':
                whereClause = 'city_code = ? AND agent_type = "city"';
                break;
            case 'district':
                whereClause = 'district_code = ? AND agent_type = "district"';
                break;
            default:
                return null;
        }
        
        const [rows] = await connection.execute(`
            SELECT id, agent_name, admin_id
            FROM fa_agent 
            WHERE ${whereClause} AND status = 'normal' AND admin_id > 0
            LIMIT 1
        `, params);
        
        return rows.length > 0 ? rows[0] : null;
        
    } catch (error) {
        console.error('查找地区代理失败:', error);
        return null;
    } finally {
        connection.release();
    }
}

/**
 * 获取设备的其他角色用户（非代理角色）
 * 保持与原有设备绑定逻辑兼容
 * @param {string} deviceId 设备ID
 * @returns {Object} 其他角色用户映射
 */
async function getOtherRolesByDevice(deviceId) {
    const connection = await pool.getConnection();
    try {
        const [deviceRows] = await connection.execute(`
            SELECT shebei_goumaizhe_id, shebei_pushezhe_id, shiti_shangjia_id, jiangpin_gongyingshang_ids
            FROM fa_device WHERE device_id = ?
        `, [deviceId]);
        
        if (deviceRows.length === 0) {
            return {};
        }
        
        const device = deviceRows[0];
        const roles = {};
        
        // 设备购买者
        if (device.shebei_goumaizhe_id) {
            roles.shebei_goumaizhe = device.shebei_goumaizhe_id;
        }
        
        // 设备铺设者
        if (device.shebei_pushezhe_id) {
            roles.shebei_pushezhe = device.shebei_pushezhe_id;
        }
        
        // 实体商家
        if (device.shiti_shangjia_id) {
            roles.shiti_shangjia = device.shiti_shangjia_id;
        }
        
        // 奖品供应商
        if (device.jiangpin_gongyingshang_ids) {
            roles.jiangpin_gongyingshang = device.jiangpin_gongyingshang_ids;
        }
        
        return roles;
        
    } catch (error) {
        console.error('获取设备其他角色失败:', error);
        return {};
    } finally {
        connection.release();
    }
}

/**
 * 获取设备的完整角色用户映射（代理+其他角色）
 * 用于替代原有的getDeviceRoleUsers方法
 * @param {string} deviceId 设备ID
 * @returns {Object} 完整的角色用户映射
 */
async function getAllRolesByDevice(deviceId) {
    try {
        // 获取地区代理
        const agents = await getAgentsByDeviceRegion(deviceId);
        
        // 获取其他角色
        const otherRoles = await getOtherRolesByDevice(deviceId);
        
        // 合并结果
        return { ...agents, ...otherRoles };
        
    } catch (error) {
        console.error('获取设备所有角色失败:', error);
        return {};
    }
}

/**
 * 验证地区代理配置的完整性
 * @param {string} provinceCode 省份代码
 * @param {string} cityCode 城市代码
 * @param {string} districtCode 区县代码
 * @returns {Object} 验证结果
 */
async function validateRegionAgents(provinceCode, cityCode, districtCode) {
    const result = {
        valid: true,
        missing: [],
        agents: {}
    };
    
    try {
        // 检查省代理
        if (provinceCode) {
            const provinceAgent = await findAgentByRegion(provinceCode, 'province');
            if (provinceAgent) {
                result.agents.province = provinceAgent;
            } else {
                result.valid = false;
                result.missing.push('省代理');
            }
        }
        
        // 检查市代理
        if (cityCode) {
            const cityAgent = await findAgentByRegion(cityCode, 'city');
            if (cityAgent) {
                result.agents.city = cityAgent;
            } else {
                result.valid = false;
                result.missing.push('市代理');
            }
        }
        
        // 检查区县代理
        if (districtCode) {
            const districtAgent = await findAgentByRegion(districtCode, 'district');
            if (districtAgent) {
                result.agents.district = districtAgent;
            } else {
                result.valid = false;
                result.missing.push('区县代理');
            }
        }
        
    } catch (error) {
        console.error('验证地区代理配置失败:', error);
        result.valid = false;
        result.error = error.message;
    }
    
    return result;
}

module.exports = {
    getAgentsByDeviceRegion,
    getAgentsByRegionCodes,
    getOtherRolesByDevice,
    getAllRolesByDevice,
    validateRegionAgents
};