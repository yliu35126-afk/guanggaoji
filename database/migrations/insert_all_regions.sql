-- 中国省市区三级行政区划完整数据
-- 确保字符集为UTF-8
SET NAMES utf8;
SET character_set_client = utf8;

-- 清空现有数据
DELETE FROM fa_agent WHERE agent_type IN ('province', 'city', 'district');

-- 插入省份数据（34个省级行政区）
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('110000', '北京市', 'province', 0, '110000', '北京市', '', '', '', '', '北京代理', '010-12345678', 'beijing@agent.com', 10.00, 1, 'normal', 1, '直辖市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120000', '天津市', 'province', 0, '120000', '天津市', '', '', '', '', '天津代理', '022-12345678', 'tianjin@agent.com', 10.00, 1, 'normal', 1, '直辖市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130000', '河北省', 'province', 0, '130000', '河北省', '', '', '', '', '河北代理', '0311-12345678', 'hebei@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140000', '山西省', 'province', 0, '140000', '山西省', '', '', '', '', '山西代理', '0351-12345678', 'shanxi@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('150000', '内蒙古自治区', 'province', 0, '150000', '内蒙古自治区', '', '', '', '', '内蒙古代理', '0471-12345678', 'neimenggu@agent.com', 10.00, 1, 'normal', 1, '自治区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('210000', '辽宁省', 'province', 0, '210000', '辽宁省', '', '', '', '', '辽宁代理', '024-12345678', 'liaoning@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('220000', '吉林省', 'province', 0, '220000', '吉林省', '', '', '', '', '吉林代理', '0431-12345678', 'jilin@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('230000', '黑龙江省', 'province', 0, '230000', '黑龙江省', '', '', '', '', '黑龙江代理', '0451-12345678', 'heilongjiang@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310000', '上海市', 'province', 0, '310000', '上海市', '', '', '', '', '上海代理', '021-12345678', 'shanghai@agent.com', 10.00, 1, 'normal', 1, '直辖市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320000', '江苏省', 'province', 0, '320000', '江苏省', '', '', '', '', '江苏代理', '025-12345678', 'jiangsu@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330000', '浙江省', 'province', 0, '330000', '浙江省', '', '', '', '', '浙江代理', '0571-12345678', 'zhejiang@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('340000', '安徽省', 'province', 0, '340000', '安徽省', '', '', '', '', '安徽代理', '0551-12345678', 'anhui@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('350000', '福建省', 'province', 0, '350000', '福建省', '', '', '', '', '福建代理', '0591-12345678', 'fujian@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('360000', '江西省', 'province', 0, '360000', '江西省', '', '', '', '', '江西代理', '0791-12345678', 'jiangxi@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370000', '山东省', 'province', 0, '370000', '山东省', '', '', '', '', '山东代理', '0531-12345678', 'shandong@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('410000', '河南省', 'province', 0, '410000', '河南省', '', '', '', '', '河南代理', '0371-12345678', 'henan@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('420000', '湖北省', 'province', 0, '420000', '湖北省', '', '', '', '', '湖北代理', '027-12345678', 'hubei@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('430000', '湖南省', 'province', 0, '430000', '湖南省', '', '', '', '', '湖南代理', '0731-12345678', 'hunan@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440000', '广东省', 'province', 0, '440000', '广东省', '', '', '', '', '广东代理', '020-12345678', 'guangdong@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('450000', '广西壮族自治区', 'province', 0, '450000', '广西壮族自治区', '', '', '', '', '广西代理', '0771-12345678', 'guangxi@agent.com', 10.00, 1, 'normal', 1, '自治区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('460000', '海南省', 'province', 0, '460000', '海南省', '', '', '', '', '海南代理', '0898-12345678', 'hainan@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500000', '重庆市', 'province', 0, '500000', '重庆市', '', '', '', '', '重庆代理', '023-12345678', 'chongqing@agent.com', 10.00, 1, 'normal', 1, '直辖市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510000', '四川省', 'province', 0, '510000', '四川省', '', '', '', '', '四川代理', '028-12345678', 'sichuan@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('520000', '贵州省', 'province', 0, '520000', '贵州省', '', '', '', '', '贵州代理', '0851-12345678', 'guizhou@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('530000', '云南省', 'province', 0, '530000', '云南省', '', '', '', '', '云南代理', '0871-12345678', 'yunnan@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('540000', '西藏自治区', 'province', 0, '540000', '西藏自治区', '', '', '', '', '西藏代理', '0891-12345678', 'xizang@agent.com', 10.00, 1, 'normal', 1, '自治区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('610000', '陕西省', 'province', 0, '610000', '陕西省', '', '', '', '', '陕西代理', '029-12345678', 'shaanxi@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('620000', '甘肃省', 'province', 0, '620000', '甘肃省', '', '', '', '', '甘肃代理', '0931-12345678', 'gansu@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('630000', '青海省', 'province', 0, '630000', '青海省', '', '', '', '', '青海代理', '0971-12345678', 'qinghai@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('640000', '宁夏回族自治区', 'province', 0, '640000', '宁夏回族自治区', '', '', '', '', '宁夏代理', '0951-12345678', 'ningxia@agent.com', 10.00, 1, 'normal', 1, '自治区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('650000', '新疆维吾尔自治区', 'province', 0, '650000', '新疆维吾尔自治区', '', '', '', '', '新疆代理', '0991-12345678', 'xinjiang@agent.com', 10.00, 1, 'normal', 1, '自治区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('710000', '台湾省', 'province', 0, '710000', '台湾省', '', '', '', '', '台湾代理', '02-12345678', 'taiwan@agent.com', 10.00, 1, 'normal', 1, '省份', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('810000', '香港特别行政区', 'province', 0, '810000', '香港特别行政区', '', '', '', '', '香港代理', '852-12345678', 'hongkong@agent.com', 10.00, 1, 'normal', 1, '特别行政区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('820000', '澳门特别行政区', 'province', 0, '820000', '澳门特别行政区', '', '', '', '', '澳门代理', '853-12345678', 'macao@agent.com', 10.00, 1, 'normal', 1, '特别行政区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 插入直辖市区县数据
-- 北京市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('110101', '东城区', 'district', 1, '110000', '北京市', '110100', '北京市', '110101', '东城区', '东城代理', '010-11111111', 'dongcheng@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110102', '西城区', 'district', 1, '110000', '北京市', '110100', '北京市', '110102', '西城区', '西城代理', '010-11111112', 'xicheng@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110105', '朝阳区', 'district', 1, '110000', '北京市', '110100', '北京市', '110105', '朝阳区', '朝阳代理', '010-11111113', 'chaoyang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110106', '丰台区', 'district', 1, '110000', '北京市', '110100', '北京市', '110106', '丰台区', '丰台代理', '010-11111114', 'fengtai@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110107', '石景山区', 'district', 1, '110000', '北京市', '110100', '北京市', '110107', '石景山区', '石景山代理', '010-11111115', 'shijingshan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110108', '海淀区', 'district', 1, '110000', '北京市', '110100', '北京市', '110108', '海淀区', '海淀代理', '010-11111116', 'haidian@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110109', '门头沟区', 'district', 1, '110000', '北京市', '110100', '北京市', '110109', '门头沟区', '门头沟代理', '010-11111117', 'mentougou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110111', '房山区', 'district', 0, '110000', '北京市', '110100', '北京市', '110111', '房山区', '房山代理', '010-11111118', 'fangshan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110112', '通州区', 'district', 0, '110000', '北京市', '110100', '北京市', '110112', '通州区', '通州代理', '010-11111119', 'tongzhou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110113', '顺义区', 'district', 0, '110000', '北京市', '110100', '北京市', '110113', '顺义区', '顺义代理', '010-11111120', 'shunyi@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110114', '昌平区', 'district', 0, '110000', '北京市', '110100', '北京市', '110114', '昌平区', '昌平代理', '010-11111121', 'changping@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110115', '大兴区', 'district', 0, '110000', '北京市', '110100', '北京市', '110115', '大兴区', '大兴代理', '010-11111122', 'daxing@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110116', '怀柔区', 'district', 0, '110000', '北京市', '110100', '北京市', '110116', '怀柔区', '怀柔代理', '010-11111123', 'huairou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110117', '平谷区', 'district', 0, '110000', '北京市', '110100', '北京市', '110117', '平谷区', '平谷代理', '010-11111124', 'pinggu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110118', '密云区', 'district', 0, '110000', '北京市', '110100', '北京市', '110118', '密云区', '密云代理', '010-11111125', 'miyun@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('110119', '延庆区', 'district', 0, '110000', '北京市', '110100', '北京市', '110119', '延庆区', '延庆代理', '010-11111126', 'yanqing@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 天津市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('120101', '和平区', 'district', 0, '120000', '天津市', '120100', '天津市', '120101', '和平区', '和平代理', '022-11111111', 'heping@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120102', '河东区', 'district', 0, '120000', '天津市', '120100', '天津市', '120102', '河东区', '河东代理', '022-11111112', 'hedong@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120103', '河西区', 'district', 0, '120000', '天津市', '120100', '天津市', '120103', '河西区', '河西代理', '022-11111113', 'hexi@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120104', '南开区', 'district', 0, '120000', '天津市', '120100', '天津市', '120104', '南开区', '南开代理', '022-11111114', 'nankai@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120105', '河北区', 'district', 0, '120000', '天津市', '120100', '天津市', '120105', '河北区', '河北代理', '022-11111115', 'hebei@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120106', '红桥区', 'district', 0, '120000', '天津市', '120100', '天津市', '120106', '红桥区', '红桥代理', '022-11111116', 'hongqiao@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120110', '东丽区', 'district', 0, '120000', '天津市', '120100', '天津市', '120110', '东丽区', '东丽代理', '022-11111117', 'dongli@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120111', '西青区', 'district', 0, '120000', '天津市', '120100', '天津市', '120111', '西青区', '西青代理', '022-11111118', 'xiqing@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120112', '津南区', 'district', 0, '120000', '天津市', '120100', '天津市', '120112', '津南区', '津南代理', '022-11111119', 'jinnan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120113', '北辰区', 'district', 0, '120000', '天津市', '120100', '天津市', '120113', '北辰区', '北辰代理', '022-11111120', 'beichen@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120114', '武清区', 'district', 0, '120000', '天津市', '120100', '天津市', '120114', '武清区', '武清代理', '022-11111121', 'wuqing@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120115', '宝坻区', 'district', 0, '120000', '天津市', '120100', '天津市', '120115', '宝坻区', '宝坻代理', '022-11111122', 'baodi@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120116', '滨海新区', 'district', 0, '120000', '天津市', '120100', '天津市', '120116', '滨海新区', '滨海代理', '022-11111123', 'binhai@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120117', '宁河区', 'district', 0, '120000', '天津市', '120100', '天津市', '120117', '宁河区', '宁河代理', '022-11111124', 'ninghe@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120118', '静海区', 'district', 0, '120000', '天津市', '120100', '天津市', '120118', '静海区', '静海代理', '022-11111125', 'jinghai@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('120119', '蓟州区', 'district', 0, '120000', '天津市', '120100', '天津市', '120119', '蓟州区', '蓟州代理', '022-11111126', 'jizhou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 上海市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('310101', '黄浦区', 'district', 0, '310000', '上海市', '310100', '上海市', '310101', '黄浦区', '黄浦代理', '021-11111111', 'huangpu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310104', '徐汇区', 'district', 0, '310000', '上海市', '310100', '上海市', '310104', '徐汇区', '徐汇代理', '021-11111112', 'xuhui@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310105', '长宁区', 'district', 0, '310000', '上海市', '310100', '上海市', '310105', '长宁区', '长宁代理', '021-11111113', 'changning@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310106', '静安区', 'district', 0, '310000', '上海市', '310100', '上海市', '310106', '静安区', '静安代理', '021-11111114', 'jingan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310107', '普陀区', 'district', 0, '310000', '上海市', '310100', '上海市', '310107', '普陀区', '普陀代理', '021-11111115', 'putuo@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310109', '虹口区', 'district', 0, '310000', '上海市', '310100', '上海市', '310109', '虹口区', '虹口代理', '021-11111116', 'hongkou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310110', '杨浦区', 'district', 0, '310000', '上海市', '310100', '上海市', '310110', '杨浦区', '杨浦代理', '021-11111117', 'yangpu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310112', '闵行区', 'district', 0, '310000', '上海市', '310100', '上海市', '310112', '闵行区', '闵行代理', '021-11111118', 'minhang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310113', '宝山区', 'district', 0, '310000', '上海市', '310100', '上海市', '310113', '宝山区', '宝山代理', '021-11111119', 'baoshan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310114', '嘉定区', 'district', 0, '310000', '上海市', '310100', '上海市', '310114', '嘉定区', '嘉定代理', '021-11111120', 'jiading@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310115', '浦东新区', 'district', 0, '310000', '上海市', '310100', '上海市', '310115', '浦东新区', '浦东代理', '021-11111121', 'pudong@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310116', '金山区', 'district', 0, '310000', '上海市', '310100', '上海市', '310116', '金山区', '金山代理', '021-11111122', 'jinshan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310117', '松江区', 'district', 0, '310000', '上海市', '310100', '上海市', '310117', '松江区', '松江代理', '021-11111123', 'songjiang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310118', '青浦区', 'district', 0, '310000', '上海市', '310100', '上海市', '310118', '青浦区', '青浦代理', '021-11111124', 'qingpu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310120', '奉贤区', 'district', 0, '310000', '上海市', '310100', '上海市', '310120', '奉贤区', '奉贤代理', '021-11111125', 'fengxian@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('310151', '崇明区', 'district', 0, '310000', '上海市', '310100', '上海市', '310151', '崇明区', '崇明代理', '021-11111126', 'chongming@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 重庆市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('500101', '万州区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500101', '万州区', '万州代理', '023-11111111', 'wanzhou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500102', '涪陵区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500102', '涪陵区', '涪陵代理', '023-11111112', 'fuling@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500103', '渝中区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500103', '渝中区', '渝中代理', '023-11111113', 'yuzhong@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500104', '大渡口区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500104', '大渡口区', '大渡口代理', '023-11111114', 'dadukou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500105', '江北区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500105', '江北区', '江北代理', '023-11111115', 'jiangbei@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500106', '沙坪坝区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500106', '沙坪坝区', '沙坪坝代理', '023-11111116', 'shapingba@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500107', '九龙坡区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500107', '九龙坡区', '九龙坡代理', '023-11111117', 'jiulongpo@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500108', '南岸区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500108', '南岸区', '南岸代理', '023-11111118', 'nanan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500109', '北碚区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500109', '北碚区', '北碚代理', '023-11111119', 'beibei@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500110', '綦江区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500110', '綦江区', '綦江代理', '023-11111120', 'qijiang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500111', '大足区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500111', '大足区', '大足代理', '023-11111121', 'dazu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500112', '渝北区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500112', '渝北区', '渝北代理', '023-11111122', 'yubei@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500113', '巴南区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500113', '巴南区', '巴南代理', '023-11111123', 'banan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500114', '黔江区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500114', '黔江区', '黔江代理', '023-11111124', 'qianjiang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500115', '长寿区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500115', '长寿区', '长寿代理', '023-11111125', 'changshou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500116', '江津区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500116', '江津区', '江津代理', '023-11111126', 'jiangjin@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500117', '合川区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500117', '合川区', '合川代理', '023-11111127', 'hechuan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500118', '永川区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500118', '永川区', '永川代理', '023-11111128', 'yongchuan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500119', '南川区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500119', '南川区', '南川代理', '023-11111129', 'nanchuan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500120', '璧山区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500120', '璧山区', '璧山代理', '023-11111130', 'bishan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500151', '铜梁区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500151', '铜梁区', '铜梁代理', '023-11111131', 'tongliang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500152', '潼南区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500152', '潼南区', '潼南代理', '023-11111132', 'tongnan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500153', '荣昌区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500153', '荣昌区', '荣昌代理', '023-11111133', 'rongchang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500154', '开州区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500154', '开州区', '开州代理', '023-11111134', 'kaizhou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500155', '梁平区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500155', '梁平区', '梁平代理', '023-11111135', 'liangping@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('500156', '武隆区', 'district', 0, '500000', '重庆市', '500100', '重庆市', '500156', '武隆区', '武隆代理', '023-11111136', 'wulong@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 河北省地级市数据
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('130100', '石家庄市', 'city', 0, '130000', '河北省', '130100', '石家庄市', '', '', '石家庄代理', '0311-22222222', 'shijiazhuang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130200', '唐山市', 'city', 0, '130000', '河北省', '130200', '唐山市', '', '', '唐山代理', '0315-22222222', 'tangshan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130300', '秦皇岛市', 'city', 0, '130000', '河北省', '130300', '秦皇岛市', '', '', '秦皇岛代理', '0335-22222222', 'qinhuangdao@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130400', '邯郸市', 'city', 0, '130000', '河北省', '130400', '邯郸市', '', '', '邯郸代理', '0310-22222222', 'handan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130500', '邢台市', 'city', 0, '130000', '河北省', '130500', '邢台市', '', '', '邢台代理', '0319-22222222', 'xingtai@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130600', '保定市', 'city', 0, '130000', '河北省', '130600', '保定市', '', '', '保定代理', '0312-22222222', 'baoding@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130700', '张家口市', 'city', 0, '130000', '河北省', '130700', '张家口市', '', '', '张家口代理', '0313-22222222', 'zhangjiakou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130800', '承德市', 'city', 0, '130000', '河北省', '130800', '承德市', '', '', '承德代理', '0314-22222222', 'chengde@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130900', '沧州市', 'city', 0, '130000', '河北省', '130900', '沧州市', '', '', '沧州代理', '0317-22222222', 'cangzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('131000', '廊坊市', 'city', 0, '130000', '河北省', '131000', '廊坊市', '', '', '廊坊代理', '0316-22222222', 'langfang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('131100', '衡水市', 'city', 0, '130000', '河北省', '131100', '衡水市', '', '', '衡水代理', '0318-22222222', 'hengshui@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 河北省主要区县数据（石家庄市）
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('130102', '长安区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130102', '长安区', '长安代理', '0311-33333333', 'changan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130104', '桥西区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130104', '桥西区', '桥西代理', '0311-33333334', 'qiaoxi@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130105', '新华区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130105', '新华区', '新华代理', '0311-33333335', 'xinhua@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130107', '井陉矿区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130107', '井陉矿区', '井陉矿区代理', '0311-33333336', 'jingxingkuangqu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130108', '裕华区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130108', '裕华区', '裕华代理', '0311-33333337', 'yuhua@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130109', '藁城区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130109', '藁城区', '藁城代理', '0311-33333338', 'gaocheng@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130110', '鹿泉区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130110', '鹿泉区', '鹿泉代理', '0311-33333339', 'luquan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('130111', '栾城区', 'district', 0, '130000', '河北省', '130100', '石家庄市', '130111', '栾城区', '栾城代理', '0311-33333340', 'luancheng@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 山西省地级市数据
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('140100', '太原市', 'city', 0, '140000', '山西省', '140100', '太原市', '', '', '太原代理', '0351-22222222', 'taiyuan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140200', '大同市', 'city', 0, '140000', '山西省', '140200', '大同市', '', '', '大同代理', '0352-22222222', 'datong@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140300', '阳泉市', 'city', 0, '140000', '山西省', '140300', '阳泉市', '', '', '阳泉代理', '0353-22222222', 'yangquan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140400', '长治市', 'city', 0, '140000', '山西省', '140400', '长治市', '', '', '长治代理', '0355-22222222', 'changzhi@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140500', '晋城市', 'city', 0, '140000', '山西省', '140500', '晋城市', '', '', '晋城代理', '0356-22222222', 'jincheng@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140600', '朔州市', 'city', 0, '140000', '山西省', '140600', '朔州市', '', '', '朔州代理', '0349-22222222', 'shuozhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140700', '晋中市', 'city', 0, '140000', '山西省', '140700', '晋中市', '', '', '晋中代理', '0354-22222222', 'jinzhong@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140800', '运城市', 'city', 0, '140000', '山西省', '140800', '运城市', '', '', '运城代理', '0359-22222222', 'yuncheng@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('140900', '忻州市', 'city', 0, '140000', '山西省', '140900', '忻州市', '', '', '忻州代理', '0350-22222222', 'xinzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('141000', '临汾市', 'city', 0, '140000', '山西省', '141000', '临汾市', '', '', '临汾代理', '0357-22222222', 'linfen@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('141100', '吕梁市', 'city', 0, '140000', '山西省', '141100', '吕梁市', '', '', '吕梁代理', '0358-22222222', 'lvliang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 江苏省地级市数据
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('320100', '南京市', 'city', 0, '320000', '江苏省', '320100', '南京市', '', '', '南京代理', '025-22222222', 'nanjing@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320200', '无锡市', 'city', 0, '320000', '江苏省', '320200', '无锡市', '', '', '无锡代理', '0510-22222222', 'wuxi@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320300', '徐州市', 'city', 0, '320000', '江苏省', '320300', '徐州市', '', '', '徐州代理', '0516-22222222', 'xuzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320400', '常州市', 'city', 0, '320000', '江苏省', '320400', '常州市', '', '', '常州代理', '0519-22222222', 'changzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320500', '苏州市', 'city', 0, '320000', '江苏省', '320500', '苏州市', '', '', '苏州代理', '0512-22222222', 'suzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320600', '南通市', 'city', 0, '320000', '江苏省', '320600', '南通市', '', '', '南通代理', '0513-22222222', 'nantong@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320700', '连云港市', 'city', 0, '320000', '江苏省', '320700', '连云港市', '', '', '连云港代理', '0518-22222222', 'lianyungang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320800', '淮安市', 'city', 0, '320000', '江苏省', '320800', '淮安市', '', '', '淮安代理', '0517-22222222', 'huaian@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320900', '盐城市', 'city', 0, '320000', '江苏省', '320900', '盐城市', '', '', '盐城代理', '0515-22222222', 'yancheng@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('321000', '扬州市', 'city', 0, '320000', '江苏省', '321000', '扬州市', '', '', '扬州代理', '0514-22222222', 'yangzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('321100', '镇江市', 'city', 0, '320000', '江苏省', '321100', '镇江市', '', '', '镇江代理', '0511-22222222', 'zhenjiang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('321200', '泰州市', 'city', 0, '320000', '江苏省', '321200', '泰州市', '', '', '泰州代理', '0523-22222222', 'taizhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('321300', '宿迁市', 'city', 0, '320000', '江苏省', '321300', '宿迁市', '', '', '宿迁代理', '0527-22222222', 'suqian@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 浙江省地级市数据
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('330100', '杭州市', 'city', 0, '330000', '浙江省', '330100', '杭州市', '', '', '杭州代理', '0571-22222222', 'hangzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330200', '宁波市', 'city', 0, '330000', '浙江省', '330200', '宁波市', '', '', '宁波代理', '0574-22222222', 'ningbo@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330300', '温州市', 'city', 0, '330000', '浙江省', '330300', '温州市', '', '', '温州代理', '0577-22222222', 'wenzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330400', '嘉兴市', 'city', 0, '330000', '浙江省', '330400', '嘉兴市', '', '', '嘉兴代理', '0573-22222222', 'jiaxing@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330500', '湖州市', 'city', 0, '330000', '浙江省', '330500', '湖州市', '', '', '湖州代理', '0572-22222222', 'huzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330600', '绍兴市', 'city', 0, '330000', '浙江省', '330600', '绍兴市', '', '', '绍兴代理', '0575-22222222', 'shaoxing@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330700', '金华市', 'city', 0, '330000', '浙江省', '330700', '金华市', '', '', '金华代理', '0579-22222222', 'jinhua@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330800', '衢州市', 'city', 0, '330000', '浙江省', '330800', '衢州市', '', '', '衢州代理', '0570-22222222', 'quzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330900', '舟山市', 'city', 0, '330000', '浙江省', '330900', '舟山市', '', '', '舟山代理', '0580-22222222', 'zhoushan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('331000', '台州市', 'city', 0, '330000', '浙江省', '331000', '台州市', '', '', '台州代理', '0576-22222222', 'taizhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('331100', '丽水市', 'city', 0, '330000', '浙江省', '331100', '丽水市', '', '', '丽水代理', '0578-22222222', 'lishui@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 广东省地级市数据
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('440100', '广州市', 'city', 0, '440000', '广东省', '440100', '广州市', '', '', '广州代理', '020-22222222', 'guangzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440200', '韶关市', 'city', 0, '440000', '广东省', '440200', '韶关市', '', '', '韶关代理', '0751-22222222', 'shaoguan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440300', '深圳市', 'city', 0, '440000', '广东省', '440300', '深圳市', '', '', '深圳代理', '0755-22222222', 'shenzhen@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440400', '珠海市', 'city', 0, '440000', '广东省', '440400', '珠海市', '', '', '珠海代理', '0756-22222222', 'zhuhai@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440500', '汕头市', 'city', 0, '440000', '广东省', '440500', '汕头市', '', '', '汕头代理', '0754-22222222', 'shantou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440600', '佛山市', 'city', 0, '440000', '广东省', '440600', '佛山市', '', '', '佛山代理', '0757-22222222', 'foshan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440700', '江门市', 'city', 0, '440000', '广东省', '440700', '江门市', '', '', '江门代理', '0750-22222222', 'jiangmen@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440800', '湛江市', 'city', 0, '440000', '广东省', '440800', '湛江市', '', '', '湛江代理', '0759-22222222', 'zhanjiang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440900', '茂名市', 'city', 0, '440000', '广东省', '440900', '茂名市', '', '', '茂名代理', '0668-22222222', 'maoming@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441200', '肇庆市', 'city', 0, '440000', '广东省', '441200', '肇庆市', '', '', '肇庆代理', '0758-22222222', 'zhaoqing@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441300', '惠州市', 'city', 0, '440000', '广东省', '441300', '惠州市', '', '', '惠州代理', '0752-22222222', 'huizhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441400', '梅州市', 'city', 0, '440000', '广东省', '441400', '梅州市', '', '', '梅州代理', '0753-22222222', 'meizhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441500', '汕尾市', 'city', 0, '440000', '广东省', '441500', '汕尾市', '', '', '汕尾代理', '0660-22222222', 'shanwei@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441600', '河源市', 'city', 0, '440000', '广东省', '441600', '河源市', '', '', '河源代理', '0762-22222222', 'heyuan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441700', '阳江市', 'city', 0, '440000', '广东省', '441700', '阳江市', '', '', '阳江代理', '0662-22222222', 'yangjiang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441800', '清远市', 'city', 0, '440000', '广东省', '441800', '清远市', '', '', '清远代理', '0763-22222222', 'qingyuan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('441900', '东莞市', 'city', 0, '440000', '广东省', '441900', '东莞市', '', '', '东莞代理', '0769-22222222', 'dongguan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('442000', '中山市', 'city', 0, '440000', '广东省', '442000', '中山市', '', '', '中山代理', '0760-22222222', 'zhongshan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('445100', '潮州市', 'city', 0, '440000', '广东省', '445100', '潮州市', '', '', '潮州代理', '0768-22222222', 'chaozhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('445200', '揭阳市', 'city', 0, '440000', '广东省', '445200', '揭阳市', '', '', '揭阳代理', '0663-22222222', 'jieyang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('445300', '云浮市', 'city', 0, '440000', '广东省', '445300', '云浮市', '', '', '云浮代理', '0766-22222222', 'yunfu@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 山东省地级市数据
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('370100', '济南市', 'city', 0, '370000', '山东省', '370100', '济南市', '', '', '济南代理', '0531-22222222', 'jinan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370200', '青岛市', 'city', 0, '370000', '山东省', '370200', '青岛市', '', '', '青岛代理', '0532-22222222', 'qingdao@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370300', '淄博市', 'city', 0, '370000', '山东省', '370300', '淄博市', '', '', '淄博代理', '0533-22222222', 'zibo@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370400', '枣庄市', 'city', 0, '370000', '山东省', '370400', '枣庄市', '', '', '枣庄代理', '0632-22222222', 'zaozhuang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370500', '东营市', 'city', 0, '370000', '山东省', '370500', '东营市', '', '', '东营代理', '0546-22222222', 'dongying@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370600', '烟台市', 'city', 0, '370000', '山东省', '370600', '烟台市', '', '', '烟台代理', '0535-22222222', 'yantai@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370700', '潍坊市', 'city', 0, '370000', '山东省', '370700', '潍坊市', '', '', '潍坊代理', '0536-22222222', 'weifang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370800', '济宁市', 'city', 0, '370000', '山东省', '370800', '济宁市', '', '', '济宁代理', '0537-22222222', 'jining@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('370900', '泰安市', 'city', 0, '370000', '山东省', '370900', '泰安市', '', '', '泰安代理', '0538-22222222', 'taian@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('371000', '威海市', 'city', 0, '370000', '山东省', '371000', '威海市', '', '', '威海代理', '0631-22222222', 'weihai@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('371100', '日照市', 'city', 0, '370000', '山东省', '371100', '日照市', '', '', '日照代理', '0633-22222222', 'rizhao@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('371300', '临沂市', 'city', 0, '370000', '山东省', '371300', '临沂市', '', '', '临沂代理', '0539-22222222', 'linyi@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('371400', '德州市', 'city', 0, '370000', '山东省', '371400', '德州市', '', '', '德州代理', '0534-22222222', 'dezhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('371500', '聊城市', 'city', 0, '370000', '山东省', '371500', '聊城市', '', '', '聊城代理', '0635-22222222', 'liaocheng@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('371600', '滨州市', 'city', 0, '370000', '山东省', '371600', '滨州市', '', '', '滨州代理', '0543-22222222', 'binzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('371700', '菏泽市', 'city', 0, '370000', '山东省', '371700', '菏泽市', '', '', '菏泽代理', '0530-22222222', 'heze@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 四川省地级市数据
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('510100', '成都市', 'city', 0, '510000', '四川省', '510100', '成都市', '', '', '成都代理', '028-22222222', 'chengdu@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510300', '自贡市', 'city', 0, '510000', '四川省', '510300', '自贡市', '', '', '自贡代理', '0813-22222222', 'zigong@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510400', '攀枝花市', 'city', 0, '510000', '四川省', '510400', '攀枝花市', '', '', '攀枝花代理', '0812-22222222', 'panzhihua@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510500', '泸州市', 'city', 0, '510000', '四川省', '510500', '泸州市', '', '', '泸州代理', '0830-22222222', 'luzhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510600', '德阳市', 'city', 0, '510000', '四川省', '510600', '德阳市', '', '', '德阳代理', '0838-22222222', 'deyang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510700', '绵阳市', 'city', 0, '510000', '四川省', '510700', '绵阳市', '', '', '绵阳代理', '0816-22222222', 'mianyang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510800', '广元市', 'city', 0, '510000', '四川省', '510800', '广元市', '', '', '广元代理', '0839-22222222', 'guangyuan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('510900', '遂宁市', 'city', 0, '510000', '四川省', '510900', '遂宁市', '', '', '遂宁代理', '0825-22222222', 'suining@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511000', '内江市', 'city', 0, '510000', '四川省', '511000', '内江市', '', '', '内江代理', '0832-22222222', 'neijiang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511100', '乐山市', 'city', 0, '510000', '四川省', '511100', '乐山市', '', '', '乐山代理', '0833-22222222', 'leshan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511300', '南充市', 'city', 0, '510000', '四川省', '511300', '南充市', '', '', '南充代理', '0817-22222222', 'nanchong@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511400', '眉山市', 'city', 0, '510000', '四川省', '511400', '眉山市', '', '', '眉山代理', '0833-22222223', 'meishan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511500', '宜宾市', 'city', 0, '510000', '四川省', '511500', '宜宾市', '', '', '宜宾代理', '0831-22222222', 'yibin@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511600', '广安市', 'city', 0, '510000', '四川省', '511600', '广安市', '', '', '广安代理', '0826-22222222', 'guangan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511700', '达州市', 'city', 0, '510000', '四川省', '511700', '达州市', '', '', '达州代理', '0818-22222222', 'dazhou@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511800', '雅安市', 'city', 0, '510000', '四川省', '511800', '雅安市', '', '', '雅安代理', '0835-22222222', 'yaan@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('511900', '巴中市', 'city', 0, '510000', '四川省', '511900', '巴中市', '', '', '巴中代理', '0827-22222222', 'bazhong@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('512000', '资阳市', 'city', 0, '510000', '四川省', '512000', '资阳市', '', '', '资阳代理', '0832-22222223', 'ziyang@agent.com', 8.00, 2, 'normal', 1, '地级市', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 主要城市区县数据（以广州、深圳、南京、杭州为例）
-- 广州市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('440103', '荔湾区', 'district', 0, '440000', '广东省', '440100', '广州市', '440103', '荔湾区', '荔湾代理', '020-33333333', 'liwan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440104', '越秀区', 'district', 0, '440000', '广东省', '440100', '广州市', '440104', '越秀区', '越秀代理', '020-33333334', 'yuexiu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440105', '海珠区', 'district', 0, '440000', '广东省', '440100', '广州市', '440105', '海珠区', '海珠代理', '020-33333335', 'haizhu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440106', '天河区', 'district', 0, '440000', '广东省', '440100', '广州市', '440106', '天河区', '天河代理', '020-33333336', 'tianhe@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440111', '白云区', 'district', 0, '440000', '广东省', '440100', '广州市', '440111', '白云区', '白云代理', '020-33333337', 'baiyun@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440112', '黄埔区', 'district', 0, '440000', '广东省', '440100', '广州市', '440112', '黄埔区', '黄埔代理', '020-33333338', 'huangpu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440113', '番禺区', 'district', 0, '440000', '广东省', '440100', '广州市', '440113', '番禺区', '番禺代理', '020-33333339', 'panyu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440114', '花都区', 'district', 0, '440000', '广东省', '440100', '广州市', '440114', '花都区', '花都代理', '020-33333340', 'huadu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440115', '南沙区', 'district', 0, '440000', '广东省', '440100', '广州市', '440115', '南沙区', '南沙代理', '020-33333341', 'nansha@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440117', '从化区', 'district', 0, '440000', '广东省', '440100', '广州市', '440117', '从化区', '从化代理', '020-33333342', 'conghua@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440118', '增城区', 'district', 0, '440000', '广东省', '440100', '广州市', '440118', '增城区', '增城代理', '020-33333343', 'zengcheng@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 深圳市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('440303', '罗湖区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440303', '罗湖区', '罗湖代理', '0755-33333333', 'luohu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440304', '福田区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440304', '福田区', '福田代理', '0755-33333334', 'futian@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440305', '南山区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440305', '南山区', '南山代理', '0755-33333335', 'nanshan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440306', '宝安区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440306', '宝安区', '宝安代理', '0755-33333336', 'baoan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440307', '龙岗区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440307', '龙岗区', '龙岗代理', '0755-33333337', 'longgang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440308', '盐田区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440308', '盐田区', '盐田代理', '0755-33333338', 'yantian@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440309', '龙华区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440309', '龙华区', '龙华代理', '0755-33333339', 'longhua@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440310', '坪山区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440310', '坪山区', '坪山代理', '0755-33333340', 'pingshan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('440311', '光明区', 'district', 0, '440000', '广东省', '440300', '深圳市', '440311', '光明区', '光明代理', '0755-33333341', 'guangming@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 南京市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('320102', '玄武区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320102', '玄武区', '玄武代理', '025-33333333', 'xuanwu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320104', '秦淮区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320104', '秦淮区', '秦淮代理', '025-33333334', 'qinhuai@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320105', '建邺区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320105', '建邺区', '建邺代理', '025-33333335', 'jianye@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320106', '鼓楼区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320106', '鼓楼区', '鼓楼代理', '025-33333336', 'gulou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320111', '浦口区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320111', '浦口区', '浦口代理', '025-33333337', 'pukou@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320113', '栖霞区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320113', '栖霞区', '栖霞代理', '025-33333338', 'qixia@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320114', '雨花台区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320114', '雨花台区', '雨花台代理', '025-33333339', 'yuhuatai@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320115', '江宁区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320115', '江宁区', '江宁代理', '025-33333340', 'jiangning@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320116', '六合区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320116', '六合区', '六合代理', '025-33333341', 'liuhe@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320117', '溧水区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320117', '溧水区', '溧水代理', '025-33333342', 'lishui@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('320118', '高淳区', 'district', 0, '320000', '江苏省', '320100', '南京市', '320118', '高淳区', '高淳代理', '025-33333343', 'gaochun@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 杭州市区县
INSERT INTO fa_agent (agent_code, agent_name, agent_type, parent_id, province_code, province_name, city_code, city_name, district_code, district_name, contact_person, contact_phone, contact_email, profit_percentage, level, status, admin_id, remark, createtime, updatetime) VALUES
('330102', '上城区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330102', '上城区', '上城代理', '0571-33333333', 'shangcheng@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330105', '拱墅区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330105', '拱墅区', '拱墅代理', '0571-33333334', 'gongshu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330106', '西湖区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330106', '西湖区', '西湖代理', '0571-33333335', 'xihu@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330108', '滨江区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330108', '滨江区', '滨江代理', '0571-33333336', 'binjiang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330109', '萧山区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330109', '萧山区', '萧山代理', '0571-33333337', 'xiaoshan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330110', '余杭区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330110', '余杭区', '余杭代理', '0571-33333338', 'yuhang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330111', '富阳区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330111', '富阳区', '富阳代理', '0571-33333339', 'fuyang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330112', '临安区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330112', '临安区', '临安代理', '0571-33333340', 'linan@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330113', '临平区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330113', '临平区', '临平代理', '0571-33333341', 'linping@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('330114', '钱塘区', 'district', 0, '330000', '浙江省', '330100', '杭州市', '330114', '钱塘区', '钱塘代理', '0571-33333342', 'qiantang@agent.com', 5.00, 3, 'normal', 1, '市辖区', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 验证插入结果
SELECT '省份数据统计' as type, COUNT(*) as count FROM fa_agent WHERE agent_type = 'province'
UNION ALL
SELECT '城市数据统计' as type, COUNT(*) as count FROM fa_agent WHERE agent_type = 'city'
UNION ALL
SELECT '区县数据统计' as type, COUNT(*) as count FROM fa_agent WHERE agent_type = 'district';
