<?php

use app\controller\AuthController;
use app\controller\AuditController;
use app\controller\BaseDataController;
use app\controller\CapaController;
use app\controller\CodeRuleController;
use app\controller\ComplaintController;
use app\controller\DeptController;
use app\controller\DictController;
use app\controller\DocumentController;
use app\controller\EightDController;
use app\controller\EquipmentController;
use app\controller\FileController;
use app\controller\FqcOqcController;
use app\controller\HealthController;
use app\controller\IqcController;
use app\controller\LabController;
use app\controller\IpqcController;
use app\controller\LogController;
use app\controller\NcrController;
use app\controller\NpiController;
use app\controller\PermissionController;
use app\controller\QualityStatController;
use app\controller\RoleController;
use app\controller\ReportController;
use app\controller\StandardController;
use app\controller\SupplierQualityController;
use app\controller\UserController;
use app\middleware\AuditLogMiddleware;
use app\middleware\AuthMiddleware;
use app\middleware\PermissionMiddleware;
use think\facade\Route;

Route::group('api', function () {
    Route::get('health', [HealthController::class, 'check']);
    Route::post('login', [AuthController::class, 'login']);

    Route::group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('user/info', [AuthController::class, 'info']);
        Route::post('user/changePassword', [UserController::class, 'changePassword']);

        Route::get('user/list', [UserController::class, 'list'])->middleware(PermissionMiddleware::class, 'system:user:list');
        Route::get('user/detail', [UserController::class, 'detail'])->middleware(PermissionMiddleware::class, 'system:user:detail');
        Route::post('user/save', [UserController::class, 'save'])->middleware(PermissionMiddleware::class, 'system:user:save');
        Route::post('user/delete', [UserController::class, 'delete'])->middleware(PermissionMiddleware::class, 'system:user:delete');
        Route::post('user/status', [UserController::class, 'status'])->middleware(PermissionMiddleware::class, 'system:user:status');
        Route::post('user/resetPassword', [UserController::class, 'resetPassword'])->middleware(PermissionMiddleware::class, 'system:user:reset');

        Route::get('role/list', [RoleController::class, 'list'])->middleware(PermissionMiddleware::class, 'system:role:list');
        Route::get('role/detail', [RoleController::class, 'detail'])->middleware(PermissionMiddleware::class, 'system:role:detail');
        Route::post('role/save', [RoleController::class, 'save'])->middleware(PermissionMiddleware::class, 'system:role:save');
        Route::post('role/delete', [RoleController::class, 'delete'])->middleware(PermissionMiddleware::class, 'system:role:delete');
        Route::post('role/permission', [RoleController::class, 'permissions'])->middleware(PermissionMiddleware::class, 'system:role:grant');

        Route::get('permission/tree', [PermissionController::class, 'tree'])->middleware(PermissionMiddleware::class, 'system:perm:list');
        Route::post('permission/save', [PermissionController::class, 'save'])->middleware(PermissionMiddleware::class, 'system:perm:save');
        Route::post('permission/delete', [PermissionController::class, 'delete'])->middleware(PermissionMiddleware::class, 'system:perm:delete');

        Route::get('dept/tree', [DeptController::class, 'tree'])->middleware(PermissionMiddleware::class, 'system:dept:list');
        Route::post('dept/save', [DeptController::class, 'save'])->middleware(PermissionMiddleware::class, 'system:dept:save');
        Route::post('dept/delete', [DeptController::class, 'delete'])->middleware(PermissionMiddleware::class, 'system:dept:delete');

        Route::get('dict/type/list', [DictController::class, 'types'])->middleware(PermissionMiddleware::class, 'system:dictType:list');
        Route::post('dict/type/save', [DictController::class, 'typeSave'])->middleware(PermissionMiddleware::class, 'system:dictType:save');
        Route::post('dict/type/delete', [DictController::class, 'typeDelete'])->middleware(PermissionMiddleware::class, 'system:dictType:delete');
        Route::get('dict/item/manageList', [DictController::class, 'manageItems'])->middleware(PermissionMiddleware::class, 'system:dictType:list');
        Route::post('dict/item/save', [DictController::class, 'itemSave'])->middleware(PermissionMiddleware::class, 'system:dictItem:save');
        Route::post('dict/item/delete', [DictController::class, 'itemDelete'])->middleware(PermissionMiddleware::class, 'system:dictItem:delete');
        Route::get('dict/item/list', [DictController::class, 'items']);

        Route::get('codeRule/list', [CodeRuleController::class, 'list'])->middleware(PermissionMiddleware::class, 'system:codeRule:list');
        Route::post('codeRule/save', [CodeRuleController::class, 'save'])->middleware(PermissionMiddleware::class, 'system:codeRule:save');
        Route::post('codeRule/delete', [CodeRuleController::class, 'delete'])->middleware(PermissionMiddleware::class, 'system:codeRule:delete');
        Route::get('code/next', [CodeRuleController::class, 'next']);

        Route::get('log/list', [LogController::class, 'list'])->middleware(PermissionMiddleware::class, 'system:log:list');
        Route::get('file/list', [FileController::class, 'list'])->middleware(PermissionMiddleware::class, 'system:file:list');
        Route::post('file/upload', [FileController::class, 'upload']);
        Route::get('file/download', [FileController::class, 'download']);

        Route::get('inspectionItem/list', [StandardController::class, 'items'])->middleware(PermissionMiddleware::class, 'std:item:list');
        Route::get('samplingPlan/list', [StandardController::class, 'samplingPlans'])->middleware(PermissionMiddleware::class, 'std:plan:list');
        Route::get('standard/list', [StandardController::class, 'list'])->middleware(PermissionMiddleware::class, 'std:sip:list');
        Route::get('standard/detail', [StandardController::class, 'detail'])->middleware(PermissionMiddleware::class, 'std:sip:list');
        Route::post('standard/save', [StandardController::class, 'save'])->middleware(PermissionMiddleware::class, 'std:sip:save');
        Route::post('standard/publish', [StandardController::class, 'publish'])->middleware(PermissionMiddleware::class, 'std:sip:publish');

        Route::get('iqc/lot/list', [IqcController::class, 'lotList'])->middleware(PermissionMiddleware::class, 'iqc:lot:list');
        Route::post('iqc/lot/save', [IqcController::class, 'lotSave'])->middleware(PermissionMiddleware::class, 'iqc:lot:save');
        Route::get('iqc/order/list', [IqcController::class, 'orderList'])->middleware(PermissionMiddleware::class, 'iqc:order:list');
        Route::post('iqc/order/save', [IqcController::class, 'orderSave'])->middleware(PermissionMiddleware::class, 'iqc:order:save');
        Route::post('iqc/order/judge', [IqcController::class, 'judge'])->middleware(PermissionMiddleware::class, 'iqc:order:judge');
        Route::post('iqc/ncr/create', [IqcController::class, 'ncrCreate'])->middleware(PermissionMiddleware::class, 'iqc:order:judge');

        Route::get('ipqc/order/list', [IpqcController::class, 'orderList'])->middleware(PermissionMiddleware::class, 'ipqc:order:list');
        Route::get('ipqc/order/detail', [IpqcController::class, 'orderDetail'])->middleware(PermissionMiddleware::class, 'ipqc:order:list');
        Route::post('ipqc/firstArticle/save', [IpqcController::class, 'firstArticleSave'])->middleware(PermissionMiddleware::class, 'ipqc:fai:save');
        Route::post('ipqc/patrol/save', [IpqcController::class, 'patrolSave'])->middleware(PermissionMiddleware::class, 'ipqc:patrol:save');
        Route::get('ipqc/lineStop/list', [IpqcController::class, 'lineStopList'])->middleware(PermissionMiddleware::class, 'ipqc:order:list');
        Route::post('ipqc/lineStop/save', [IpqcController::class, 'lineStopSave'])->middleware(PermissionMiddleware::class, 'ipqc:stop:save');
        Route::post('ipqc/lineStop/approve', [IpqcController::class, 'lineStopApprove'])->middleware(PermissionMiddleware::class, 'ipqc:stop:approve');
        Route::post('ipqc/lineStop/resume', [IpqcController::class, 'lineStopResume'])->middleware(PermissionMiddleware::class, 'ipqc:stop:resume');

        Route::get('fqc/order/list', [FqcOqcController::class, 'fqcList'])->middleware(PermissionMiddleware::class, 'fqc:order:list');
        Route::post('fqc/order/judge', [FqcOqcController::class, 'fqcJudge'])->middleware(PermissionMiddleware::class, 'fqc:order:judge');
        Route::get('oqc/shipment/list', [FqcOqcController::class, 'oqcList'])->middleware(PermissionMiddleware::class, 'oqc:ship:list');
        Route::post('oqc/shipment/judge', [FqcOqcController::class, 'oqcJudge'])->middleware(PermissionMiddleware::class, 'oqc:ship:judge');

        Route::get('ncr/list', [NcrController::class, 'list'])->middleware(PermissionMiddleware::class, 'ncr:list');
        Route::post('ncr/mrb', [NcrController::class, 'mrb'])->middleware(PermissionMiddleware::class, 'ncr:mrb');
        Route::post('ncr/dispose', [NcrController::class, 'dispose'])->middleware(PermissionMiddleware::class, 'ncr:dispose');

        Route::get('complaint/list', [ComplaintController::class, 'list'])->middleware(PermissionMiddleware::class, 'cmp:list');
        Route::post('complaint/save', [ComplaintController::class, 'save'])->middleware(PermissionMiddleware::class, 'cmp:save');
        Route::post('complaint/reply', [ComplaintController::class, 'reply'])->middleware(PermissionMiddleware::class, 'cmp:reply');
        Route::get('8d/list', [EightDController::class, 'list'])->middleware(PermissionMiddleware::class, 'd8:list');
        Route::post('8d/save', [EightDController::class, 'save'])->middleware(PermissionMiddleware::class, 'd8:save');
        Route::post('8d/submit', [EightDController::class, 'submit'])->middleware(PermissionMiddleware::class, 'd8:submit');
        Route::get('capa/list', [CapaController::class, 'list'])->middleware(PermissionMiddleware::class, 'capa:list');
        Route::post('capa/save', [CapaController::class, 'save'])->middleware(PermissionMiddleware::class, 'capa:save');
        Route::post('capa/verify', [CapaController::class, 'verify'])->middleware(PermissionMiddleware::class, 'capa:verify');

        Route::get('lab/sample/list', [LabController::class, 'sampleList'])->middleware(PermissionMiddleware::class, 'lab:sample:list');
        Route::post('lab/sample/admit', [LabController::class, 'sampleAdmit'])->middleware(PermissionMiddleware::class, 'lab:sample:admit');
        Route::post('lab/sample/create', [LabController::class, 'sampleCreate'])->middleware(PermissionMiddleware::class, 'lab:sample:create');
        Route::get('lab/task/list', [LabController::class, 'taskList'])->middleware(PermissionMiddleware::class, 'lab:task:list');
        Route::post('lab/task/finish', [LabController::class, 'taskFinish'])->middleware(PermissionMiddleware::class, 'lab:task:finish');
        Route::post('lab/task/create', [LabController::class, 'taskCreate'])->middleware(PermissionMiddleware::class, 'lab:task:create');
        Route::get('equipment/list', [EquipmentController::class, 'list'])->middleware(PermissionMiddleware::class, 'lab:equip:list');
        Route::post('equipment/calibrate', [EquipmentController::class, 'calibrate'])->middleware(PermissionMiddleware::class, 'lab:equip:calibrate');

        Route::get('document/list', [DocumentController::class, 'list'])->middleware(PermissionMiddleware::class, 'doc:list');
        Route::post('document/save', [DocumentController::class, 'save'])->middleware(PermissionMiddleware::class, 'doc:save');
        Route::get('audit/list', [AuditController::class, 'list'])->middleware(PermissionMiddleware::class, 'audit:list');
        Route::post('audit/save', [AuditController::class, 'save'])->middleware(PermissionMiddleware::class, 'audit:save');

        Route::get('npi/list', [NpiController::class, 'list'])->middleware(PermissionMiddleware::class, 'npi:list');
        Route::post('npi/save', [NpiController::class, 'save'])->middleware(PermissionMiddleware::class, 'npi:save');

        Route::get('supplierAssess/list', [SupplierQualityController::class, 'assessList'])->middleware(PermissionMiddleware::class, 'sup:assess:list');
        Route::post('supplierAssess/save', [SupplierQualityController::class, 'assessSave'])->middleware(PermissionMiddleware::class, 'sup:assess:save');
        Route::get('supplierImprove/list', [SupplierQualityController::class, 'improveList'])->middleware(PermissionMiddleware::class, 'sup:improve:list');
        Route::post('supplierImprove/verify', [SupplierQualityController::class, 'improveVerify'])->middleware(PermissionMiddleware::class, 'sup:improve:verify');

        Route::get('stat/yield', [QualityStatController::class, 'yield'])->middleware(PermissionMiddleware::class, 'stat:yield');
        Route::get('stat/defect', [QualityStatController::class, 'defect'])->middleware(PermissionMiddleware::class, 'stat:defect');
        Route::get('stat/trend', [QualityStatController::class, 'trend'])->middleware(PermissionMiddleware::class, 'stat:trend');
        Route::get('stat/dashboard', [QualityStatController::class, 'dashboard'])->middleware(PermissionMiddleware::class, 'stat:dashboard');
        Route::get('kpi/list', [QualityStatController::class, 'kpis'])->middleware(PermissionMiddleware::class, 'stat:kpi:list');

        Route::post('report/export', [ReportController::class, 'export'])->middleware(PermissionMiddleware::class, 'report:export');

        Route::get('supplier/list', [BaseDataController::class, 'list'])->middleware(PermissionMiddleware::class, 'base:supplier:list');
        Route::get('supplier/detail', [BaseDataController::class, 'detail'])->middleware(PermissionMiddleware::class, 'base:supplier:detail');
        Route::post('supplier/save', [BaseDataController::class, 'save'])->middleware(PermissionMiddleware::class, 'base:supplier:save');
        Route::post('supplier/delete', [BaseDataController::class, 'delete'])->middleware(PermissionMiddleware::class, 'base:supplier:delete');

        Route::get('material/list', [BaseDataController::class, 'list'])->middleware(PermissionMiddleware::class, 'base:material:list');
        Route::get('material/detail', [BaseDataController::class, 'detail'])->middleware(PermissionMiddleware::class, 'base:material:detail');
        Route::post('material/save', [BaseDataController::class, 'save'])->middleware(PermissionMiddleware::class, 'base:material:save');
        Route::post('material/delete', [BaseDataController::class, 'delete'])->middleware(PermissionMiddleware::class, 'base:material:delete');

        Route::get('product/list', [BaseDataController::class, 'list'])->middleware(PermissionMiddleware::class, 'base:product:list');
        Route::get('product/detail', [BaseDataController::class, 'detail'])->middleware(PermissionMiddleware::class, 'base:product:detail');
        Route::post('product/save', [BaseDataController::class, 'save'])->middleware(PermissionMiddleware::class, 'base:product:save');
        Route::post('product/delete', [BaseDataController::class, 'delete'])->middleware(PermissionMiddleware::class, 'base:product:delete');

        Route::get('customer/list', [BaseDataController::class, 'list'])->middleware(PermissionMiddleware::class, 'base:customer:list');
        Route::get('customer/detail', [BaseDataController::class, 'detail'])->middleware(PermissionMiddleware::class, 'base:customer:detail');
        Route::post('customer/save', [BaseDataController::class, 'save'])->middleware(PermissionMiddleware::class, 'base:customer:save');
        Route::post('customer/delete', [BaseDataController::class, 'delete'])->middleware(PermissionMiddleware::class, 'base:customer:delete');

        Route::get('process/list', [BaseDataController::class, 'list'])->middleware(PermissionMiddleware::class, 'base:process:list');
        Route::get('process/detail', [BaseDataController::class, 'detail'])->middleware(PermissionMiddleware::class, 'base:process:detail');
        Route::post('process/save', [BaseDataController::class, 'save'])->middleware(PermissionMiddleware::class, 'base:process:save');
        Route::post('process/delete', [BaseDataController::class, 'delete'])->middleware(PermissionMiddleware::class, 'base:process:delete');

        Route::get('defectCode/list', [BaseDataController::class, 'list'])->middleware(PermissionMiddleware::class, 'base:defect:list');
        Route::get('defectCode/detail', [BaseDataController::class, 'detail'])->middleware(PermissionMiddleware::class, 'base:defect:detail');
        Route::post('defectCode/save', [BaseDataController::class, 'save'])->middleware(PermissionMiddleware::class, 'base:defect:save');
        Route::post('defectCode/delete', [BaseDataController::class, 'delete'])->middleware(PermissionMiddleware::class, 'base:defect:delete');
    })->middleware([AuthMiddleware::class, AuditLogMiddleware::class]);
});
