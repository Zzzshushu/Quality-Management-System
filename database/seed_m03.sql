-- M03 检验项目与 GB/T 2828.1 常用抽样方案初始化（可重复执行）
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO qms_inspection_item (item_code,item_name,category,unit,method,standard_desc,status)
VALUES
('IT-APP-001','外观检查','外观',NULL,'目视检查','无划伤、脏污、变形、缺件','1'),
('IT-DIM-001','长度尺寸','尺寸','mm','卡尺测量','按 SIP 明细的 LSL/USL 判定','1'),
('IT-FUN-001','功能检查','功能',NULL,'功能测试','功能正常，无异常报警','1'),
('IT-REL-001','可靠性检查','可靠性',NULL,'按测试规范','测试结果满足规范要求','1')
ON DUPLICATE KEY UPDATE item_name=VALUES(item_name),category=VALUES(category),unit=VALUES(unit),method=VALUES(method),standard_desc=VALUES(standard_desc),status=VALUES(status);

INSERT INTO qms_sampling_plan (plan_code,plan_name,std_ref,aql,lot_min,lot_max,sample_size,ac,re,status)
VALUES
('SP-AQL1.0-500','AQL 1.0 / 批量 1-500','GB/T 2828.1','1.000',1,500,50,1,2,1),
('SP-AQL1.0-1200','AQL 1.0 / 批量 501-1200','GB/T 2828.1','1.000',501,1200,80,2,3,1),
('SP-AQL1.0-3200','AQL 1.0 / 批量 1201-3200','GB/T 2828.1','1.000',1201,3200,125,3,4,1),
('SP-AQL1.0-10000','AQL 1.0 / 批量 3201-10000','GB/T 2828.1','1.000',3201,10000,200,5,6,1)
ON DUPLICATE KEY UPDATE plan_name=VALUES(plan_name),std_ref=VALUES(std_ref),aql=VALUES(aql),lot_min=VALUES(lot_min),lot_max=VALUES(lot_max),sample_size=VALUES(sample_size),ac=VALUES(ac),re=VALUES(re),status=VALUES(status);
