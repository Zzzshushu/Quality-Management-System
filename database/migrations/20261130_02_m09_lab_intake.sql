-- Add dedicated write permissions for sample intake and task creation.
USE `qms`;

SET @lab_menu = (SELECT id FROM qms_permission WHERE perm_code = 'lab:sample:list' LIMIT 1);
INSERT INTO qms_permission (parent_id, perm_type, perm_name, perm_code, path, sort, status)
VALUES
  (@lab_menu, 2, '登记样品', 'lab:sample:create', '/api/lab/sample/create', 55, 1),
  (@lab_menu, 2, '创建测试任务', 'lab:task:create', '/api/lab/task/create', 65, 1)
ON DUPLICATE KEY UPDATE parent_id = VALUES(parent_id), path = VALUES(path), status = 1, deleted_at = NULL;

INSERT INTO qms_role_permission (role_id, permission_id)
SELECT rp.role_id, new_perm.id
FROM qms_role_permission rp
JOIN qms_permission previous_perm ON previous_perm.id = rp.permission_id AND previous_perm.deleted_at IS NULL
JOIN qms_permission new_perm ON new_perm.perm_code = CASE previous_perm.perm_code
  WHEN 'lab:sample:admit' THEN 'lab:sample:create'
  WHEN 'lab:task:finish' THEN 'lab:task:create'
END
WHERE rp.deleted_at IS NULL
ON DUPLICATE KEY UPDATE deleted_at = NULL;
