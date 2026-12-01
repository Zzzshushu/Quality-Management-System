<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { onLoad } from '@dcloudio/uni-app';
import AppShell from '../../components/AppShell.vue';
import { auditApi, documentApi } from '../../api/m10';
import { npiApi } from '../../api/m11';
import { useAuthStore } from '../../store/auth';
import { uploadFile } from '../../utils/request';

const auth = useAuthStore();
const activeTab = ref('document');
const loading = ref(false);
const error = ref('');
const pageSize = 20;

const documents = ref([]);
const documentTotal = ref(0);
const documentPage = ref(1);
const documentFilters = reactive({ keyword: '', doc_type: '', status: '' });

const audits = ref([]);
const auditTotal = ref(0);
const auditPage = ref(1);
const auditFilters = reactive({ keyword: '', audit_type: '', status: '' });

const dialogOpen = ref(false);
const canViewNpi = computed(() => auth.hasPermission('npi:list'));
const npiLink = reactive({ kind: '', recordId: null, linked: false, projectId: '', keyword: '', projects: [], loading: false });
const dialogMode = ref('');
const dialogSaving = ref(false);
const dialogError = ref('');
const uploading = ref(false);
const documentForm = reactive(emptyDocument());
const auditForm = reactive(emptyAudit());

const documentTypes = ['SIP', 'PFMEA', '控制计划', '程序文件', '记录'];
const auditTypes = ['内部', '客户', '第三方'];

const tabs = computed(() =>
  [
    { key: 'document', label: '体系文件与版本', visible: auth.hasPermission('doc:list') },
    { key: 'audit', label: '稽核计划与记录', visible: auth.hasPermission('audit:list') }
  ].filter((item) => item.visible)
);
const documentPages = computed(() => Math.max(1, Math.ceil(documentTotal.value / pageSize)));
const auditPages = computed(() => Math.max(1, Math.ceil(auditTotal.value / pageSize)));
const draftDocuments = computed(() => documents.value.filter((row) => Number(row.status) < 3).length);
const overdueAudits = computed(() => audits.value.filter((row) => row.is_overdue).length);
const ncAudits = computed(() => audits.value.filter((row) => Number(row.nc_count) > 0).length);
const dialogTitle = computed(() => {
  if (dialogMode.value === 'npi-link') return '关联 NPI 项目';
  if (dialogMode.value === 'document-create') return '新建体系文件';
  if (dialogMode.value === 'document-edit') return `编辑体系文件 · ${documentForm.doc_no}`;
  if (dialogMode.value === 'audit-create') return '新建稽核计划';
  if (dialogMode.value === 'audit-edit') return `编辑稽核 · ${auditForm.audit_no}`;
  return `完成稽核 · ${auditForm.audit_no}`;
});

function localDate() {
  const date = new Date();
  const pad = (value) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function emptyDocument() {
  return {
    id: null,
    doc_no: '',
    doc_name: '',
    doc_type: '程序文件',
    version: 'V1.0',
    effective_date: '',
    owner_id: '',
    file_id: '',
    file_name: '',
    remark: ''
  };
}

function emptyAudit() {
  return {
    id: null,
    audit_no: '',
    audit_type: '内部',
    plan_date: localDate(),
    audit_date: '',
    scope: '',
    auditor: auth.user?.real_name || auth.user?.username || '',
    finding: '',
    nc_count: 0,
    report_file_id: '',
    report_file_name: '',
    status: 1
  };
}

function documentStatusClass(status) {
  return { 1: 'wait', 2: 'review', 3: 'closed', 4: 'muted-badge' }[Number(status)] || '';
}

function auditStatusClass(status) {
  return { 1: 'wait', 2: 'review', 3: 'closed' }[Number(status)] || '';
}

async function loadDocuments() {
  if (!auth.hasPermission('doc:list')) return;
  try {
    const result = await documentApi.list({ page: documentPage.value, page_size: pageSize, ...documentFilters });
    documents.value = result.list || [];
    documentTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadAudits() {
  if (!auth.hasPermission('audit:list')) return;
  try {
    const result = await auditApi.list({ page: auditPage.value, page_size: pageSize, ...auditFilters });
    audits.value = result.list || [];
    auditTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadAll() {
  loading.value = true;
  error.value = '';
  await Promise.all([loadDocuments(), loadAudits()]);
  loading.value = false;
}

function searchDocuments() {
  documentPage.value = 1;
  loadDocuments();
}

function searchAudits() {
  auditPage.value = 1;
  loadAudits();
}

function goPage(kind, target) {
  if (kind === 'document') {
    if (target < 1 || target > documentPages.value) return;
    documentPage.value = target;
    loadDocuments();
  } else {
    if (target < 1 || target > auditPages.value) return;
    auditPage.value = target;
    loadAudits();
  }
}

function switchTab(tab) {
  if (!tabs.value.some((item) => item.key === tab)) return;
  activeTab.value = tab;
}

function resetDialog() {
  dialogError.value = '';
}

function openDocumentCreate() {
  resetDialog();
  Object.assign(documentForm, emptyDocument(), { owner_id: auth.user?.id || '' });
  dialogMode.value = 'document-create';
  dialogOpen.value = true;
}

function openDocumentEdit(row) {
  resetDialog();
  Object.assign(documentForm, {
    id: row.id,
    doc_no: row.doc_no,
    doc_name: row.doc_name,
    doc_type: row.doc_type || '程序文件',
    version: row.version || 'V1.0',
    effective_date: row.effective_date || '',
    owner_id: row.owner_id || auth.user?.id || '',
    file_id: row.file_id || '',
    file_name: row.file_name || '',
    remark: row.remark || ''
  });
  dialogMode.value = 'document-edit';
  dialogOpen.value = true;
}

async function submitDocument() {
  dialogError.value = '';
  if (!documentForm.doc_name.trim()) {
    dialogError.value = '请填写文件名称';
    return;
  }
  dialogSaving.value = true;
  try {
    await documentApi.save({
      id: documentForm.id || undefined,
      doc_no: documentForm.doc_no || undefined,
      doc_name: documentForm.doc_name,
      doc_type: documentForm.doc_type,
      version: documentForm.version,
      effective_date: documentForm.effective_date || null,
      owner_id: documentForm.owner_id ? Number(documentForm.owner_id) : undefined,
      file_id: documentForm.file_id ? Number(documentForm.file_id) : null,
      remark: documentForm.remark
    });
    dialogOpen.value = false;
    uni.showToast({ title: documentForm.id ? '文件已保存' : '草稿已创建', icon: 'success' });
    await loadDocuments();
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

async function transitionDocument(row, status) {
  error.value = '';
  try {
    const payload = { id: row.id, status };
    if (status === 3) payload.effective_date = localDate();
    await documentApi.save(payload);
    const messages = { 2: '已提交评审', 3: '文件已发布生效', 4: '文件已作废' };
    uni.showToast({ title: messages[status], icon: 'success' });
    await loadDocuments();
  } catch (e) {
    error.value = e.message;
  }
}

function chooseDocumentFile() {
  chooseFile(async (file) => {
    uploading.value = true;
    try {
      const uploaded = await uploadFile('/api/file/upload', file.path, { biz_type: 'document' });
      documentForm.file_id = uploaded.id;
      documentForm.file_name = uploaded.file_name;
      uni.showToast({ title: '附件已上传', icon: 'success' });
    } catch (e) {
      dialogError.value = e.message;
    } finally {
      uploading.value = false;
    }
  });
}

function openAuditCreate() {
  resetDialog();
  Object.assign(auditForm, emptyAudit());
  dialogMode.value = 'audit-create';
  dialogOpen.value = true;
}

function openAuditEdit(row) {
  resetDialog();
  Object.assign(auditForm, {
    id: row.id,
    audit_no: row.audit_no,
    audit_type: row.audit_type || '内部',
    plan_date: row.plan_date || localDate(),
    audit_date: row.audit_date || '',
    scope: row.scope || '',
    auditor: row.auditor || '',
    finding: row.finding || '',
    nc_count: Number(row.nc_count || 0),
    report_file_id: row.report_file_id || '',
    report_file_name: row.report_file_name || '',
    status: Number(row.status)
  });
  dialogMode.value = 'audit-edit';
  dialogOpen.value = true;
}

function openAuditComplete(row) {
  openAuditEdit(row);
  auditForm.status = 3;
  auditForm.audit_date = row.audit_date || localDate();
  dialogMode.value = 'audit-complete';
}

async function startAudit(row) {
  error.value = '';
  try {
    await auditApi.save({ id: row.id, status: 2 });
    uni.showToast({ title: '稽核已开始', icon: 'success' });
    await loadAudits();
  } catch (e) {
    error.value = e.message;
  }
}

async function submitAudit() {
  dialogError.value = '';
  if (!auditForm.audit_type || !auditForm.plan_date || !auditForm.scope.trim() || !auditForm.auditor.trim()) {
    dialogError.value = '稽核类型、计划日期、范围和稽核员为必填项';
    return;
  }
  if (dialogMode.value === 'audit-complete') {
    if (!auditForm.audit_date) {
      dialogError.value = '请填写实际稽核日期';
      return;
    }
    if (Number(auditForm.nc_count) > 0 && !auditForm.finding.trim()) {
      dialogError.value = '存在不符合项时必须填写稽核发现';
      return;
    }
  }
  dialogSaving.value = true;
  try {
    await auditApi.save({
      id: auditForm.id || undefined,
      audit_no: auditForm.audit_no || undefined,
      audit_type: auditForm.audit_type,
      plan_date: auditForm.plan_date,
      audit_date: auditForm.audit_date || null,
      scope: auditForm.scope,
      auditor: auditForm.auditor,
      finding: auditForm.finding,
      nc_count: Number(auditForm.nc_count || 0),
      report_file_id: auditForm.report_file_id ? Number(auditForm.report_file_id) : null,
      status: dialogMode.value === 'audit-complete' ? 3 : undefined
    });
    dialogOpen.value = false;
    uni.showToast({ title: dialogMode.value === 'audit-complete' ? '稽核已完成' : '稽核记录已保存', icon: 'success' });
    await loadAudits();
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

function chooseAuditFile() {
  chooseFile(async (file) => {
    uploading.value = true;
    try {
      const uploaded = await uploadFile('/api/file/upload', file.path, { biz_type: 'audit' });
      auditForm.report_file_id = uploaded.id;
      auditForm.report_file_name = uploaded.file_name;
      uni.showToast({ title: '报告已上传', icon: 'success' });
    } catch (e) {
      dialogError.value = e.message;
    } finally {
      uploading.value = false;
    }
  });
}

function viewNpiProject(id) {
  uni.navigateTo({ url: '/pages/npi/index?id=' + encodeURIComponent(id) });
}

async function searchNpiProjects() {
  if (npiLink.loading) return;
  npiLink.loading = true;
  npiLink.projectId = '';
  dialogError.value = '';
  try {
    const result = await npiApi.list({ keyword: npiLink.keyword.trim(), page: 1, page_size: 20 });
    npiLink.projects = result.list || [];
  } catch (e) {
    npiLink.projects = [];
    dialogError.value = e.message || '查询 NPI 项目失败';
  } finally {
    npiLink.loading = false;
  }
}

function openNpiLink(kind, row) {
  resetDialog();
  Object.assign(npiLink, { kind, recordId: row.id, linked: Boolean(row.npi_project_id), keyword: '', projects: [] });
  dialogMode.value = 'npi-link';
  dialogOpen.value = true;
  searchNpiProjects();
}

async function saveNpiLink(projectId) {
  dialogSaving.value = true;
  dialogError.value = '';
  try {
    const isDocument = npiLink.kind === 'document';
    const api = isDocument ? documentApi : auditApi;
    await api.save({ id: npiLink.recordId, action: 'link_npi', npi_project_id: projectId });
    dialogOpen.value = false;
    uni.showToast({ title: projectId ? '已关联 NPI 项目' : '已解除关联', icon: 'success' });
    await (isDocument ? loadDocuments() : loadAudits());
  } catch (e) {
    dialogError.value = e.message || '保存关联失败';
  } finally {
    dialogSaving.value = false;
  }
}

function chooseFile(onSelected) {
  if (typeof uni.chooseFile !== 'function') {
    uni.showToast({ title: '当前环境不支持附件选择', icon: 'none' });
    return;
  }
  uni.chooseFile({
    count: 1,
    type: 'all',
    extension: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'png', 'jpg', 'jpeg'],
    success(result) {
      const path = result.tempFiles?.[0]?.path || result.tempFilePaths?.[0];
      if (path) onSelected({ path });
    }
  });
}

onLoad(async (options) => {
  if (!auth.user && auth.token) {
    try {
      await auth.loadProfile();
    } catch {
      auth.clearSession();
      uni.reLaunch({ url: '/pages/login/index' });
      return;
    }
  }
  if (options?.tab && tabs.value.some((item) => item.key === options.tab)) {
    activeTab.value = options.tab;
  }
  await loadAll();
});

onMounted(() => {
  if (!tabs.value.length) error.value = '当前角色没有体系文件或稽核的访问权限';
});
</script>

<template>
  <AppShell class="document-workspace quality-detail">
    <view class="module-head">
      <view>
        <view class="eyebrow">DOCUMENT CONTROL</view>
        <view class="module-title">体系文件与稽核管理</view>
        <view class="module-sub">文件版本发布、作废控制与稽核计划、发现、不符合项闭环</view>
      </view>
      <view class="head-stats">
        <view class="head-stat"
          ><text class="stat-number">{{ draftDocuments }}</text
          ><text class="stat-label">本页未生效文件</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ overdueAudits }}</text
          ><text class="stat-label">本页逾期稽核</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ ncAudits }}</text
          ><text class="stat-label">本页含不符合项</text></view
        >
      </view>
    </view>

    <view class="tabs">
      <view
        v-for="tab in tabs"
        :key="tab.key"
        class="tab"
        :class="{ active: activeTab === tab.key }"
        @click="switchTab(tab.key)"
        >{{ tab.label }}</view
      >
    </view>
    <view v-if="error" class="error">{{ error }}</view>

    <view v-if="activeTab === 'document'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input
              v-model="documentFilters.keyword"
              placeholder="文件编号、名称、版本或备注"
              @confirm="searchDocuments"
          /></label>
          <label class="field"
            ><text>文件类型</text
            ><select v-model="documentFilters.doc_type">
              <option value="">全部</option>
              <option v-for="type in documentTypes" :key="type" :value="type">{{ type }}</option>
            </select></label
          >
          <label class="field"
            ><text>状态</text
            ><select v-model="documentFilters.status">
              <option value="">全部</option>
              <option value="1">草稿</option>
              <option value="2">评审</option>
              <option value="3">生效</option>
              <option value="4">作废</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchDocuments">查询</button
          ><button v-if="auth.hasPermission('doc:save')" class="primary" @click="openDocumentCreate">
            新建文件
          </button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
          <table class="data-table document-table">
            <thead>
              <tr>
                <th>文件</th>
                <th>类型 / 版本</th>
                <th>编制人</th>
                <th>附件</th>
                <th>生效日期</th>
                <th>状态</th>
                <th class="workspace-row-operations">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in documents" :key="row.id">
                <td>
                  <view class="strong">{{ row.doc_no }}</view><view class="sub">{{ row.doc_name }}</view>
                </td>
                <td>
                  <view>{{ row.doc_type || '-' }}</view><view class="sub">{{ row.version }}</view>
                </td>
                <td>{{ row.owner_name || '-' }}</td>
                <td>
                  <view v-if="row.file_name" class="file-name">{{ row.file_name }}</view><view v-else class="muted"
                    >未关联附件</view
                  >
                </td>
                <td>{{ row.effective_date || '-' }}</td>
                <td>
                  <span class="badge" :class="documentStatusClass(row.status)">{{ row.status_name }}</span>
                </td>
                <td class="actions">
                  <button
                    v-if="canViewNpi && row.npi_project_id"
                    class="small secondary"
                    @click="viewNpiProject(row.npi_project_id)"
                  >查看 NPI</button>
                  <button
                    v-if="canViewNpi && auth.hasPermission('doc:save')"
                    class="small secondary"
                    @click="openNpiLink('document', row)"
                  >{{ row.npi_project_id ? '更改关联' : '关联 NPI' }}</button>
                  <button
                    v-if="auth.hasPermission('doc:save') && row.can_edit"
                    class="small secondary"
                    @click="openDocumentEdit(row)"
                  >
                    编辑
                  </button>
                  <button
                    v-if="auth.hasPermission('doc:save') && row.can_review"
                    class="small primary"
                    @click="transitionDocument(row, 2)"
                  >
                    提交评审
                  </button>
                  <button
                    v-if="auth.hasPermission('doc:save') && row.can_publish && row.file_id"
                    class="small success"
                    @click="transitionDocument(row, 3)"
                  >
                    发布生效
                  </button>
                  <span v-if="row.can_publish && !row.file_id" class="muted">需先上传附件</span>
                  <button
                    v-if="auth.hasPermission('doc:save') && row.can_obsolete"
                    class="small danger-button"
                    @click="transitionDocument(row, 4)"
                  >
                    作废
                  </button>
                  <span v-if="Number(row.status) === 4" class="muted">已结束</span>
                </td>
              </tr>
              <tr v-if="!documents.length">
                <td colspan="7" class="empty">{{ loading ? '正在加载' : '暂无体系文件' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ documentPage }} / {{ documentPages }} 页，共 {{ documentTotal }} 条</text
          ><view class="pager-actions"
            ><button
              class="secondary small"
              :disabled="documentPage <= 1"
              @click="goPage('document', documentPage - 1)"
            >
              上一页</button
            ><button
              class="secondary small"
              :disabled="documentPage >= documentPages"
              @click="goPage('document', documentPage + 1)"
            >
              下一页
            </button></view
          ></view
        >
      </view>
    </view>

    <view v-if="activeTab === 'audit'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input v-model="auditFilters.keyword" placeholder="稽核单号、范围、稽核员或发现" @confirm="searchAudits"
          /></label>
          <label class="field"
            ><text>稽核类型</text
            ><select v-model="auditFilters.audit_type">
              <option value="">全部</option>
              <option v-for="type in auditTypes" :key="type" :value="type">{{ type }}</option>
            </select></label
          >
          <label class="field"
            ><text>状态</text
            ><select v-model="auditFilters.status">
              <option value="">全部</option>
              <option value="1">计划</option>
              <option value="2">进行中</option>
              <option value="3">已完成</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchAudits">查询</button
          ><button v-if="auth.hasPermission('audit:save')" class="primary" @click="openAuditCreate">
            新建稽核
          </button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
          <table class="data-table audit-table">
            <thead>
              <tr>
                <th>稽核单</th>
                <th>类型 / 范围</th>
                <th>稽核员</th>
                <th>计划 / 实际日期</th>
                <th>不符合项</th>
                <th>报告</th>
                <th>状态</th>
                <th class="workspace-row-operations">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in audits" :key="row.id">
                <td>
                  <view class="strong">{{ row.audit_no }}</view><view v-if="row.is_overdue" class="overdue"
                    >已逾期</view
                  >
                </td>
                <td>
                  <view>{{ row.audit_type || '-' }}</view><view class="sub scope-text">{{ row.scope || '-' }}</view>
                </td>
                <td>{{ row.auditor || '-' }}</td>
                <td>
                  <view>{{ row.plan_date || '-' }}</view><view class="sub">实际 {{ row.audit_date || '-' }}</view>
                </td>
                <td>
                  <span class="badge" :class="Number(row.nc_count) > 0 ? 'bad' : 'closed'"
                    >{{ row.nc_count || 0 }} 项</span
                  ><view v-if="row.finding" class="sub finding-text">{{ row.finding }}</view>
                </td>
                <td>
                  <view v-if="row.report_file_name" class="file-name">{{ row.report_file_name }}</view><view
                    v-else
                    class="muted"
                    >未上传</view
                  >
                </td>
                <td>
                  <span class="badge" :class="auditStatusClass(row.status)">{{ row.status_name }}</span>
                </td>
                <td class="actions">
                  <button
                    v-if="canViewNpi && row.npi_project_id"
                    class="small secondary"
                    @click="viewNpiProject(row.npi_project_id)"
                  >查看 NPI</button>
                  <button
                    v-if="canViewNpi && auth.hasPermission('audit:save')"
                    class="small secondary"
                    @click="openNpiLink('audit', row)"
                  >{{ row.npi_project_id ? '更改关联' : '关联 NPI' }}</button>
                  <button
                    v-if="auth.hasPermission('audit:save') && row.can_edit"
                    class="small secondary"
                    @click="openAuditEdit(row)"
                  >
                    编辑
                  </button>
                  <button
                    v-if="auth.hasPermission('audit:save') && row.can_start"
                    class="small primary"
                    @click="startAudit(row)"
                  >
                    开始稽核
                  </button>
                  <button
                    v-if="auth.hasPermission('audit:save') && row.can_complete"
                    class="small success"
                    @click="openAuditComplete(row)"
                  >
                    完成稽核
                  </button>
                  <span v-if="Number(row.status) === 3" class="muted">已归档</span>
                </td>
              </tr>
              <tr v-if="!audits.length">
                <td colspan="8" class="empty">{{ loading ? '正在加载' : '暂无稽核记录' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ auditPage }} / {{ auditPages }} 页，共 {{ auditTotal }} 条</text
          ><view class="pager-actions"
            ><button class="secondary small" :disabled="auditPage <= 1" @click="goPage('audit', auditPage - 1)">
              上一页</button
            ><button
              class="secondary small"
              :disabled="auditPage >= auditPages"
              @click="goPage('audit', auditPage + 1)"
            >
              下一页
            </button></view
          ></view
        >
      </view>
    </view>

    <view v-if="dialogOpen" class="modal-mask">
      <view class="modal-card workspace-dialog" :class="{ 'modal-wide': dialogMode.startsWith('audit') }">
        <view class="modal-title">{{ dialogTitle }}</view><view class="workspace-dialog-body">
        <view v-if="dialogError" class="error">{{ dialogError }}</view>

        <view v-if="dialogMode === 'npi-link'" class="form-grid">
          <label class="field">
            <text>项目编号或名称</text>
            <input v-model="npiLink.keyword" placeholder="输入关键词" @confirm="searchNpiProjects" />
          </label>
          <button class="secondary" :disabled="npiLink.loading || dialogSaving" @click="searchNpiProjects">
            {{ npiLink.loading ? '查询中' : '查询项目' }}
          </button>
          <label class="field full">
            <text>项目</text>
            <select v-model="npiLink.projectId" :disabled="npiLink.loading || dialogSaving">
              <option value="">{{ npiLink.projects.length ? '请选择项目' : '没有匹配项目' }}</option>
              <option v-for="project in npiLink.projects" :key="project.id" :value="project.id">
                {{ project.npi_no }} · {{ project.project_name }}
              </option>
            </select>
          </label>
        </view>

        <view v-if="dialogMode.startsWith('document')" class="form-grid">
          <view class="flow-note full"
            >新建文件自动生成 DOC 编号。文件须经草稿、评审、发布生效；发布时必须关联附件，生效后仅可作废。</view
          >
          <label class="form-field"
            ><text>文件编号</text
            ><input v-model="documentForm.doc_no" placeholder="留空自动生成" :disabled="Boolean(documentForm.id)"
          /></label>
          <label class="form-field"
            ><text>文件名称 *</text><input v-model="documentForm.doc_name" placeholder="文件正式名称"
          /></label>
          <label class="form-field"
            ><text>文件类型</text
            ><select v-model="documentForm.doc_type">
              <option v-for="type in documentTypes" :key="type" :value="type">{{ type }}</option>
            </select></label
          >
          <label class="form-field"
            ><text>版本</text><input v-model="documentForm.version" placeholder="例如 V1.0"
          /></label>
          <label class="form-field"
            ><text>生效日期</text><input v-model="documentForm.effective_date" type="date"
          /></label>
          <label class="form-field"
            ><text>编制人 ID</text><input v-model="documentForm.owner_id" type="number" placeholder="默认当前用户"
          /></label>
          <view class="form-field full"
            ><text>文件附件</text
            ><view class="upload-row"
              ><button class="secondary small" :disabled="uploading" @click="chooseDocumentFile">
                {{ uploading ? '正在上传' : '选择并上传附件' }}</button
              ><text class="upload-name">{{ documentForm.file_name || '尚未选择附件' }}</text></view
            ></view
          >
          <label class="form-field full"
            ><text>备注</text><textarea v-model="documentForm.remark" placeholder="版本变更或适用范围说明" />
          </label>
        </view>

        <view v-if="dialogMode.startsWith('audit')" class="form-grid">
          <view class="flow-note full"
            >稽核按计划、进行中、已完成流转。完成时必须填写实际日期；存在不符合项时必须记录稽核发现。</view
          >
          <label class="form-field"
            ><text>稽核单号</text
            ><input v-model="auditForm.audit_no" placeholder="留空自动生成" :disabled="Boolean(auditForm.id)"
          /></label>
          <label class="form-field"
            ><text>稽核类型 *</text
            ><select v-model="auditForm.audit_type">
              <option v-for="type in auditTypes" :key="type" :value="type">{{ type }}</option>
            </select></label
          >
          <label class="form-field"><text>计划日期 *</text><input v-model="auditForm.plan_date" type="date" /></label>
          <label class="form-field"
            ><text>实际日期</text
            ><input
              v-model="auditForm.audit_date"
              type="date"
              :disabled="dialogMode !== 'audit-complete' && !auditForm.audit_date"
          /></label>
          <label class="form-field full"
            ><text>稽核范围 *</text><input v-model="auditForm.scope" placeholder="部门、过程、产品线或体系范围"
          /></label>
          <label class="form-field"
            ><text>稽核员 *</text><input v-model="auditForm.auditor" placeholder="姓名或外部审核员"
          /></label>
          <label class="form-field"
            ><text>不符合项数量</text><input v-model="auditForm.nc_count" type="number" min="0" max="9999"
          /></label>
          <label class="form-field full"
            ><text>稽核发现 / 不符合项</text
            ><textarea v-model="auditForm.finding" placeholder="逐项描述发现、依据和受影响过程" />
          </label>
          <view class="form-field full"
            ><text>稽核报告附件</text
            ><view class="upload-row"
              ><button class="secondary small" :disabled="uploading" @click="chooseAuditFile">
                {{ uploading ? '正在上传' : '选择并上传报告' }}</button
              ><text class="upload-name">{{ auditForm.report_file_name || '尚未选择报告' }}</text></view
            ></view
          >
        </view>

        </view><view class="modal-actions">
          <button class="secondary" :disabled="dialogSaving || (dialogMode === 'npi-link' && npiLink.loading)" @click="dialogOpen = false">取消</button>
          <template v-if="dialogMode === 'npi-link'">
            <button v-if="npiLink.linked" class="secondary" :disabled="dialogSaving || npiLink.loading" @click="saveNpiLink(null)">解除关联</button>
            <button class="primary" :disabled="dialogSaving || npiLink.loading || !npiLink.projectId" @click="saveNpiLink(npiLink.projectId)">保存关联</button>
          </template>
          <button
            v-if="dialogMode.startsWith('document')"
            class="primary"
            :disabled="dialogSaving"
            @click="submitDocument"
          >
            {{ dialogSaving ? '正在保存' : '保存草稿' }}
          </button>
          <button v-if="dialogMode.startsWith('audit')" class="primary" :disabled="dialogSaving" @click="submitAudit">
            {{ dialogSaving ? '正在保存' : dialogMode === 'audit-complete' ? '确认完成' : '保存稽核' }}
          </button>
        </view>
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.module-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 24px;
  padding: 24px;
  margin-bottom: 18px;
  border-radius: 16px;
  color: #fff;
  background: var(--qms-header-gradient);
}
.eyebrow {
  color: var(--qms-header-muted);
  font-size: 11px;
  letter-spacing: 1.6px;
}
.module-title {
  margin: 8px 0;
  font-size: 25px;
  font-weight: 750;
}
.module-sub {
  color: var(--qms-header-muted);
}
.head-stats {
  display: flex;
  gap: 12px;
}
.head-stat {
  min-width: 116px;
  padding: 12px 14px;
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.1);
  text-align: right;
}
.stat-number {
  display: block;
  font-size: 26px;
  font-weight: 800;
}
.stat-label {
  color: var(--qms-header-muted);
  font-size: 11px;
}
.tabs {
  display: flex;
  gap: 8px;
  margin-bottom: 14px;
}
.tab {
  padding: 9px 16px;
  border-radius: 8px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  cursor: pointer;
}
.tab.active {
  background: var(--qms-primary);
  color: #fff;
  box-shadow: 0 5px 16px rgba(23, 105, 224, 0.2);
}
.panel {
  background: var(--qms-surface);
  border: 1px solid var(--qms-border);
  border-radius: var(--qms-radius);
}
.toolbar-panel {
  display: flex;
  gap: 16px;
  align-items: flex-end;
  padding: 16px;
  margin-bottom: 14px;
}
.filter-grid {
  flex: 1;
  display: grid;
  grid-template-columns: 2fr repeat(2, 1fr);
  gap: 12px;
}
.field,
.form-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  color: var(--qms-text-secondary);
  font-size: 12px;
}
.field input,
.field select,
.form-field input,
.form-field select,
.form-field textarea {
  width: 100%;
  box-sizing: border-box;
  border: 1px solid var(--qms-border-strong);
  border-radius: 7px;
  padding: 8px 9px;
  background: var(--qms-surface);
  color: var(--qms-heading);
}
.form-field textarea {
  min-height: 96px;
  resize: vertical;
}
.toolbar-actions {
  display: flex;
  gap: 8px;
}
.table-panel {
  padding: 16px;
}
.table-wrap {
  overflow-x: auto;
}
.data-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.document-table {
  min-width: 1080px;
}
.audit-table {
  min-width: 1320px;
}
.data-table th {
  padding: 10px;
  text-align: left;
  background: var(--qms-surface-muted);
  color: var(--qms-text-secondary);
  font-weight: 600;
  white-space: nowrap;
}
.data-table td {
  padding: 12px 10px;
  border-top: 1px solid var(--qms-border);
  vertical-align: top;
  color: var(--qms-text);
}
.strong {
  font-weight: 650;
  color: var(--qms-heading);
}
.sub {
  color: var(--qms-text-muted);
  font-size: 12px;
  margin-top: 3px;
}
.muted {
  color: var(--qms-text-muted);
  font-size: 12px;
}
.file-name {
  color: var(--qms-primary);
  font-size: 12px;
  max-width: 180px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.scope-text {
  max-width: 260px;
}
.finding-text {
  max-width: 280px;
  overflow: hidden;
  text-overflow: ellipsis;
}
.overdue {
  margin-top: 5px;
  color: var(--qms-danger);
  font-size: 12px;
  font-weight: 650;
}
.badge {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 12px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  white-space: nowrap;
}
.badge.wait {
  background: var(--qms-warning-soft);
  color: var(--qms-warning);
}
.badge.review {
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
}
.badge.closed {
  background: var(--qms-success-soft);
  color: var(--qms-success);
}
.badge.bad {
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
}
.badge.muted-badge {
  background: #eef1f6;
  color: #64748b;
}
.actions {
  min-width: 108px;
}
.actions button + button {
  margin-top: 6px;
}
.empty {
  text-align: center;
  padding: 38px !important;
  color: #8893a4;
}
.pager {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding-top: 14px;
  color: var(--qms-text-secondary);
  font-size: 12px;
}
.pager-actions {
  display: flex;
  gap: 8px;
}
.error {
  padding: 11px 13px;
  margin-bottom: 12px;
  border-radius: 8px;
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
}
.modal-mask {
  position: fixed;
  inset: 0;
  z-index: 50;
  background: rgba(8, 20, 35, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}
.modal-card {
  width: min(800px, 96vw);
  max-height: 92vh;
  overflow-y: auto;
  padding: 22px;
  border-radius: 14px;
  background: var(--qms-surface);
  box-shadow: 0 24px 80px rgba(8, 20, 35, 0.28);
}
.modal-wide {
  width: min(980px, 97vw);
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  color: var(--qms-heading);
  margin-bottom: 14px;
}
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
.full {
  grid-column: 1 / -1;
}
.flow-note {
  padding: 10px 12px;
  border-radius: 8px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  font-size: 12px;
}
.upload-row {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 34px;
}
.upload-name {
  color: #6f7b8e;
  font-size: 12px;
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
}
button {
  border: 0;
  border-radius: 7px;
  padding: 9px 15px;
  cursor: pointer;
}
button.primary {
  color: #fff;
  background: var(--qms-primary);
}
button.success {
  color: #fff;
  background: var(--qms-success);
}
button.secondary {
  color: var(--qms-primary);
  background: var(--qms-primary-soft);
}
button.danger-button {
  color: var(--qms-danger);
  background: var(--qms-danger-soft);
}
button.small {
  padding: 6px 10px;
  font-size: 12px;
}
button:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
@media (max-width: 1100px) {
  .toolbar-panel {
    align-items: stretch;
    flex-direction: column;
  }
  .filter-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .wide-field {
    grid-column: 1 / -1;
  }
}
@media (max-width: 760px) {
  .module-head {
    align-items: flex-start;
    flex-direction: column;
  }
  .head-stats {
    flex-wrap: wrap;
  }
  .head-stat {
    text-align: left;
  }
  .filter-grid,
  .form-grid {
    grid-template-columns: 1fr;
  }
  .full,
  .wide-field {
    grid-column: auto;
  }
  .tabs {
    overflow-x: auto;
  }
}
.document-workspace .document-table { min-width: 920px; }
.document-workspace .audit-table { min-width: 1110px; }
.document-workspace .upload-row { flex-wrap: wrap; align-items: center; }
.document-workspace .data-table td:first-child { min-width: 160px; overflow-wrap: anywhere; }
</style>
