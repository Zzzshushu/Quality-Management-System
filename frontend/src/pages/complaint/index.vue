<script setup>
import { computed, reactive, ref } from 'vue';
import { onLoad } from '@dcloudio/uni-app';
import AppShell from '../../components/AppShell.vue';
import SearchableRecordSelect from '../../components/SearchableRecordSelect.vue';
import { userApi } from '../../api/system';
import { ncrApi } from '../../api/ncr';
import { auditApi } from '../../api/m10';
import { baseDataApi } from '../../api/base';
import { capaApi, complaintApi, eightDApi } from '../../api/m08';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const activeTab = ref('complaint');
const customers = ref([]);
const products = ref([]);
const loading = ref(false);
const error = ref('');

const complaints = ref([]);
const complaintTotal = ref(0);
const complaintPage = ref(1);
const complaintFilters = reactive({ keyword: '', status: '', level: '', need_8d: '' });

const reports = ref([]);
const reportTotal = ref(0);
const reportPage = ref(1);
const reportFilters = reactive({ keyword: '', status: '' });

const capas = ref([]);
const capaTotal = ref(0);
const capaPage = ref(1);
const capaFilters = reactive({ keyword: '', source_type: '', status: '', verify_result: '' });
const pageSize = 20;

const dialogOpen = ref(false);
const dialogMode = ref('');
const dialogSaving = ref(false);
const dialogError = ref('');
const current = ref(null);
const complaintForm = reactive(emptyComplaint());
const reportForm = reactive(emptyReport());
const capaForm = reactive(emptyCapa());
const verifyForm = reactive({ verify_result: 1 });
const capaSourceLabel = ref('');
const capaSources = {
  NCR: { permission: 'ncr:list', list: ncrApi.list, number: 'ncr_no' },
  COMPLAINT: { permission: 'cmp:list', list: complaintApi.list, number: 'complaint_no' },
  '8D': { permission: 'd8:list', list: eightDApi.list, number: 'report_no' },
  AUDIT: { permission: 'audit:list', list: auditApi.list, number: 'audit_no' }
};
const capaSourceLookup = computed(() => capaSources[capaForm.source_type]);

async function searchHandlers(keyword) {
  const result = await userApi.list({ page: 1, page_size: 30, status: 1, keyword });
  return (result.list || []).map((user) => ({
    id: user.id,
    label: user.real_name && user.real_name !== user.username ? `${user.real_name}（${user.username}）` : user.username
  }));
}

async function searchCapaSources(keyword) {
  const source = capaSourceLookup.value;
  const result = await source.list({ page: 1, page_size: 30, keyword });
  return (result.list || []).map((row) => ({ id: row.id, label: row[source.number] }));
}

function resetCapaSource() {
  capaForm.source_id = '';
  capaSourceLabel.value = '';
}

const tabs = computed(() =>
  [
    { key: 'complaint', label: '客诉处理', visible: auth.hasPermission('cmp:list') },
    { key: '8d', label: '8D 报告', visible: auth.hasPermission('d8:list') },
    { key: 'capa', label: 'CAPA 改进', visible: auth.hasPermission('capa:list') }
  ].filter((item) => item.visible)
);
const showTabs = computed(() => {
  // #ifdef H5
  return tabs.value.length > 1;
  // #endif
  // #ifndef H5
  return true;
  // #endif
});
const complaintPages = computed(() => Math.max(1, Math.ceil(complaintTotal.value / pageSize)));
const reportPages = computed(() => Math.max(1, Math.ceil(reportTotal.value / pageSize)));
const capaPages = computed(() => Math.max(1, Math.ceil(capaTotal.value / pageSize)));
const openComplaints = computed(() => complaints.value.filter((row) => Number(row.status) < 4).length);
const openReports = computed(() => reports.value.filter((row) => Number(row.status) < 3).length);
const openCapas = computed(() => capas.value.filter((row) => Number(row.status) < 3).length);
const dialogTitle = computed(() => {
  if (dialogMode.value === 'complaint-create') return '登记客诉';
  if (dialogMode.value === 'complaint-edit') return `编辑客诉 · ${current.value?.complaint_no || ''}`;
  if (dialogMode.value === 'complaint-reply') return `客诉回复 · ${current.value?.complaint_no || ''}`;
  if (dialogMode.value === '8d-create') return '新建 8D 报告';
  if (dialogMode.value === '8d-edit') return `编辑 8D · ${current.value?.report_no || ''}`;
  if (dialogMode.value === 'capa-create') return '新建 CAPA';
  if (dialogMode.value === 'capa-edit') return `编辑 CAPA · ${current.value?.capa_no || ''}`;
  return 'CAPA 效果验证';
});

function localDate() {
  const date = new Date();
  const pad = (value) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function emptyComplaint() {
  return {
    id: null,
    customer_id: '',
    product_id: '',
    complaint_date: localDate(),
    level: 1,
    source: '',
    description: '',
    qty_affected: '0',
    need_8d: false,
    handler_id: '',
    remark: '',
    reply: '',
    close: false
  };
}

function emptyReport() {
  return {
    id: null,
    complaint_id: '',
    d1_team: '',
    d2_problem: '',
    d3_containment: '',
    d4_root_cause: '',
    d5_corrective: '',
    d6_implement: '',
    d7_prevent: '',
    d8_close: '',
    owner_id: '',
    due_date: ''
  };
}

function emptyCapa() {
  return {
    id: null,
    source_type: 'COMPLAINT',
    source_id: '',
    problem_desc: '',
    root_cause: '',
    action: '',
    action_type: 1,
    owner_id: '',
    dept_id: '',
    due_date: '',
    complete_date: '',
    status: 1
  };
}

function complaintStatus(status) {
  return { 1: '待处理', 2: '处理中', 3: '已回复', 4: '已关闭' }[Number(status)] || '-';
}

function reportStatus(status) {
  return { 1: '进行中', 2: '待审核', 3: '已关闭' }[Number(status)] || '-';
}

function capaStatus(status) {
  return { 1: '进行中', 2: '待验证', 3: '已关闭' }[Number(status)] || '-';
}

function statusClass(status, closedStatus = 3) {
  const value = Number(status);
  return value === closedStatus ? 'closed' : value === 3 ? 'replied' : value === 2 ? 'review' : 'wait';
}

function levelText(level) {
  return { 1: '一般', 2: '重要', 3: '重大' }[Number(level)] || '-';
}

function verifyText(result) {
  return { 1: '有效', 2: '无效', 3: '待验证' }[Number(result)] || '-';
}

async function loadOptions() {
  const [customerResult, productResult] = await Promise.all([
    baseDataApi.list('customer', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('product', { page: 1, page_size: 100, status: 1 })
  ]);
  customers.value = customerResult.list || [];
  products.value = productResult.list || [];
}

async function loadComplaints() {
  if (!auth.hasPermission('cmp:list')) return;
  try {
    const result = await complaintApi.list({ page: complaintPage.value, page_size: pageSize, ...complaintFilters });
    complaints.value = result.list || [];
    complaintTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadReports() {
  if (!auth.hasPermission('d8:list')) return;
  try {
    const result = await eightDApi.list({ page: reportPage.value, page_size: pageSize, ...reportFilters });
    reports.value = result.list || [];
    reportTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadCapas() {
  if (!auth.hasPermission('capa:list')) return;
  try {
    const result = await capaApi.list({ page: capaPage.value, page_size: pageSize, ...capaFilters });
    capas.value = result.list || [];
    capaTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadAll() {
  loading.value = true;
  error.value = '';
  await Promise.all([loadComplaints(), loadReports(), loadCapas()]);
  loading.value = false;
}

function searchComplaints() {
  complaintPage.value = 1;
  loadComplaints();
}

function searchReports() {
  reportPage.value = 1;
  loadReports();
}

function searchCapas() {
  capaPage.value = 1;
  loadCapas();
}

function goComplaintPage(target) {
  if (target < 1 || target > complaintPages.value) return;
  complaintPage.value = target;
  loadComplaints();
}

function goReportPage(target) {
  if (target < 1 || target > reportPages.value) return;
  reportPage.value = target;
  loadReports();
}

function goCapaPage(target) {
  if (target < 1 || target > capaPages.value) return;
  capaPage.value = target;
  loadCapas();
}

function resetDialog() {
  dialogError.value = '';
  current.value = null;
}

function openComplaintCreate() {
  resetDialog();
  Object.assign(complaintForm, emptyComplaint(), { handler_id: auth.user?.id || '' });
  dialogMode.value = 'complaint-create';
  dialogOpen.value = true;
}

function openComplaintEdit(row) {
  resetDialog();
  current.value = row;
  Object.assign(complaintForm, {
    id: row.id,
    customer_id: row.customer_id,
    product_id: row.product_id || '',
    complaint_date: row.complaint_date,
    level: Number(row.level),
    source: row.source || '',
    description: row.description || '',
    qty_affected: row.qty_affected,
    need_8d: Number(row.need_8d) === 1,
    handler_id: row.handler_id || '',
    remark: row.remark || '',
    reply: '',
    close: false
  });
  dialogMode.value = 'complaint-edit';
  dialogOpen.value = true;
}

function openComplaintReply(row) {
  resetDialog();
  current.value = row;
  Object.assign(complaintForm, emptyComplaint(), {
    id: row.id,
    reply: row.reply_content || '',
    close: false
  });
  dialogMode.value = 'complaint-reply';
  dialogOpen.value = true;
}

async function submitComplaint() {
  dialogError.value = '';
  dialogSaving.value = true;
  try {
    if (dialogMode.value === 'complaint-reply') {
      await complaintApi.reply({ id: complaintForm.id, reply: complaintForm.reply, close: complaintForm.close });
      uni.showToast({ title: complaintForm.close ? '客诉已关闭' : '客诉已回复', icon: 'success' });
    } else {
      await complaintApi.save({
        id: complaintForm.id || undefined,
        customer_id: Number(complaintForm.customer_id),
        product_id: complaintForm.product_id ? Number(complaintForm.product_id) : null,
        complaint_date: complaintForm.complaint_date,
        level: Number(complaintForm.level),
        source: complaintForm.source,
        description: complaintForm.description,
        qty_affected: complaintForm.qty_affected,
        need_8d: complaintForm.need_8d ? 1 : 0,
        handler_id: complaintForm.handler_id ? Number(complaintForm.handler_id) : undefined,
        remark: complaintForm.remark
      });
      uni.showToast({ title: '客诉登记已保存', icon: 'success' });
    }
    dialogOpen.value = false;
    await Promise.all([loadComplaints(), loadReports()]);
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

async function openRelatedReport(row) {
  if (!row?.report_no) return;
  activeTab.value = '8d';
  reportFilters.keyword = row.report_no;
  reportPage.value = 1;
  await loadReports();
}

function openReportCreate() {
  resetDialog();
  Object.assign(reportForm, emptyReport(), { owner_id: auth.user?.id || '' });
  dialogMode.value = '8d-create';
  dialogOpen.value = true;
}

function openReportCreateFromComplaint(row) {
  resetDialog();
  Object.assign(reportForm, emptyReport(), {
    complaint_id: row.id,
    d2_problem: row.description || '',
    owner_id: row.handler_id || auth.user?.id || ''
  });
  dialogMode.value = '8d-create';
  dialogOpen.value = true;
}

function openReportEdit(row) {
  resetDialog();
  current.value = row;
  Object.assign(reportForm, {
    id: row.id,
    complaint_id: row.complaint_id || '',
    d1_team: row.d1_team || '',
    d2_problem: row.d2_problem || '',
    d3_containment: row.d3_containment || '',
    d4_root_cause: row.d4_root_cause || '',
    d5_corrective: row.d5_corrective || '',
    d6_implement: row.d6_implement || '',
    d7_prevent: row.d7_prevent || '',
    d8_close: row.d8_close || '',
    owner_id: row.owner_id || '',
    due_date: row.due_date || ''
  });
  dialogMode.value = '8d-edit';
  dialogOpen.value = true;
}

async function submitReport() {
  dialogError.value = '';
  dialogSaving.value = true;
  try {
    await eightDApi.save({
      ...reportForm,
      id: reportForm.id || undefined,
      complaint_id: reportForm.complaint_id ? Number(reportForm.complaint_id) : null,
      owner_id: reportForm.owner_id ? Number(reportForm.owner_id) : undefined,
      due_date: reportForm.due_date || null
    });
    uni.showToast({ title: '8D 报告已保存', icon: 'success' });
    dialogOpen.value = false;
    await Promise.all([loadReports(), loadComplaints()]);
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

async function submitReportState(row, targetStatus) {
  error.value = '';
  try {
    await eightDApi.submit({ id: row.id, target_status: targetStatus });
    uni.showToast({ title: targetStatus === 2 ? '已提交审核' : '8D 已关闭', icon: 'success' });
    await Promise.all([loadReports(), loadComplaints()]);
  } catch (e) {
    error.value = e.message;
  }
}

function openCapaCreate(sourceType = 'COMPLAINT', sourceId = '', sourceLabel = '') {
  resetDialog();
  capaSourceLabel.value = sourceLabel;
  Object.assign(capaForm, emptyCapa(), {
    source_type: sourceType,
    source_id: sourceId,
    owner_id: auth.user?.id || ''
  });
  dialogMode.value = 'capa-create';
  dialogOpen.value = true;
}

function openCapaEdit(row) {
  resetDialog();
  current.value = row;
  capaSourceLabel.value = row.source_no || '';
  Object.assign(capaForm, {
    id: row.id,
    source_type: row.source_type,
    source_id: row.source_id || '',
    problem_desc: row.problem_desc || '',
    root_cause: row.root_cause || '',
    action: row.action || '',
    action_type: Number(row.action_type || 1),
    owner_id: row.owner_id || '',
    dept_id: row.dept_id || '',
    due_date: row.due_date || '',
    complete_date: row.complete_date || '',
    status: Number(row.status || 1)
  });
  dialogMode.value = 'capa-edit';
  dialogOpen.value = true;
}

function openCapaVerify(row) {
  resetDialog();
  current.value = row;
  verifyForm.verify_result = 1;
  dialogMode.value = 'capa-verify';
  dialogOpen.value = true;
}

async function submitCapa() {
  dialogError.value = '';
  dialogSaving.value = true;
  try {
    if (dialogMode.value === 'capa-verify') {
      await capaApi.verify({ id: current.value.id, verify_result: Number(verifyForm.verify_result) });
      uni.showToast({
        title: Number(verifyForm.verify_result) === 1 ? '验证有效，CAPA 已关闭' : '验证无效，已回到进行中',
        icon: 'none'
      });
    } else {
      await capaApi.save({
        ...capaForm,
        id: capaForm.id || undefined,
        source_id: capaForm.source_id ? Number(capaForm.source_id) : null,
        owner_id: capaForm.owner_id ? Number(capaForm.owner_id) : undefined,
        dept_id: capaForm.dept_id ? Number(capaForm.dept_id) : null,
        due_date: capaForm.due_date || null,
        complete_date: capaForm.complete_date || null,
        status: Number(capaForm.status)
      });
      uni.showToast({ title: Number(capaForm.status) === 2 ? '已提交验证' : 'CAPA 已保存', icon: 'success' });
    }
    dialogOpen.value = false;
    await loadCapas();
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

function switchTab(tab) {
  if (!tabs.value.some((item) => item.key === tab)) return;
  activeTab.value = tab;
}

let pageOptions = {};
onLoad((options) => {
  pageOptions = options || {};
});

async function initializePage() {
  if (!tabs.value.length) {
    error.value = '当前角色没有客诉、8D 或 CAPA 的访问权限';
    return;
  }
  const options = pageOptions;
  activeTab.value = tabs.value.some((item) => item.key === options.tab) ? options.tab : tabs.value[0].key;
  const filters = { complaint: complaintFilters, '8d': reportFilters, capa: capaFilters }[activeTab.value];
  const status = String(options.status ?? '');
  if ((activeTab.value === 'complaint' ? ['1', '2', '3', '4'] : ['1', '2', '3']).includes(status)) {
    filters.status = status;
  }
  if (options?.source_type && auth.hasPermission('capa:save')) {
    openCapaCreate(options.source_type, options.source_id || '');
  }
  await loadAll();
  if (auth.hasPermission('cmp:save')) {
    try {
      await loadOptions();
    } catch (e) {
      error.value = e.message;
    }
    if (activeTab.value === 'complaint' && options.action === 'create') openComplaintCreate();
  }
}
</script>

<template>
  <AppShell :active-tab="activeTab" @ready="initializePage">
    <view class="module-head">
      <view>
        <view class="module-title">客诉与改进闭环</view>
        <view class="module-sub">客诉受理、D1-D8 根因改进与 CAPA 效果验证统一追踪。</view>
      </view>
      <view class="head-stats">
        <view class="head-stat"
          ><text class="stat-number">{{ openComplaints }}</text
          ><text class="stat-label">本页未关闭客诉</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ openReports }}</text
          ><text class="stat-label">本页进行中 8D</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ openCapas }}</text
          ><text class="stat-label">本页未关闭 CAPA</text></view
        >
      </view>
    </view>

    <view v-if="dialogOpen" class="modal-mask" @click.self="dialogOpen = false">
      <view class="modal-card" role="dialog" aria-modal="true" aria-labelledby="m08-dialog-title">
        <view id="m08-dialog-title" class="modal-title">{{ dialogTitle }}</view>
        <view class="modal-body">
          <view v-if="dialogMode.startsWith('complaint')" class="form-grid">
            <template v-if="dialogMode !== 'complaint-reply'">
              <label class="form-field"
                ><text>客户 *</text
                ><select v-model="complaintForm.customer_id">
                  <option value="">请选择客户</option>
                  <option v-for="item in customers" :key="item.id" :value="item.id">{{ item.customer_name }}</option>
                </select></label
              >
              <label class="form-field"
                ><text>产品</text
                ><select v-model="complaintForm.product_id">
                  <option value="">不关联产品</option>
                  <option v-for="item in products" :key="item.id" :value="item.id">{{ item.product_name }}</option>
                </select></label
              >
              <label class="form-field"
                ><text>投诉日期 *</text><input v-model="complaintForm.complaint_date" type="date"
              /></label>
              <label class="form-field"
                ><text>客诉级别</text
                ><select v-model="complaintForm.level">
                  <option value="1">一般</option>
                  <option value="2">重要</option>
                  <option value="3">重大</option>
                </select></label
              >
              <label class="form-field"
                ><text>来源</text><input v-model="complaintForm.source" maxlength="32" placeholder="邮件 / 电话 / 门户"
              /></label>
              <label class="form-field"
                ><text>影响数量</text><input v-model="complaintForm.qty_affected" placeholder="DECIMAL 18,4"
              /></label>
              <SearchableRecordSelect
                v-if="auth.hasPermission('system:user:list')"
                v-model="complaintForm.handler_id"
                label="处理人"
                placeholder="按姓名或账号搜索"
                empty-label="默认当前用户"
                :selected-label="current?.handler_name || auth.displayName"
                :search="searchHandlers"
              />
              <label v-else class="form-field"
                ><text>处理人</text
                ><input
                  v-model="complaintForm.handler_id"
                  type="number"
                  placeholder="无用户名录权限，留空则保留默认处理人"
              /></label>
              <label class="check-field"
                ><switch :checked="complaintForm.need_8d" @change="complaintForm.need_8d = $event.detail.value" /><text
                  >需要 8D 改进</text
                ></label
              >
              <label class="form-field full"
                ><text>投诉内容</text
                ><textarea
                  v-model="complaintForm.description"
                  maxlength="1000"
                  placeholder="客户反馈、批次、不良现象和影响范围"
                />
              </label>
              <label class="form-field full"
                ><text>备注</text><textarea v-model="complaintForm.remark" maxlength="255" placeholder="内部备注" />
              </label>
            </template>
            <template v-else>
              <view class="flow-note full"
                ><text>{{ current?.complaint_no }}</text
                ><text>{{ current?.customer_name }}</text
                ><text>{{ current?.status_name }}</text
                ><text v-if="current?.report_no">8D：{{ current.report_no }}</text></view
              >
              <label class="form-field full"
                ><text>客户回复内容 *</text
                ><textarea v-model="complaintForm.reply" maxlength="255" placeholder="填写回复客户的内容" />
              </label>
              <label class="check-field"
                ><switch :checked="complaintForm.close" @change="complaintForm.close = $event.detail.value" /><text
                  >回复后关闭客诉（需 8D 已关闭）</text
                ></label
              >
            </template>
          </view>

          <view v-if="dialogMode.startsWith('8d')" class="form-grid d8-grid">
            <label class="form-field"
              ><text>关联客诉 ID</text><input v-model="reportForm.complaint_id" type="number" placeholder="可选"
            /></label>
            <label class="form-field"
              ><text>负责人 ID</text><input v-model="reportForm.owner_id" type="number" placeholder="默认当前用户"
            /></label>
            <label class="form-field"><text>提交期限</text><input v-model="reportForm.due_date" type="date" /></label>
            <label class="form-field full"
              ><text>D1 成立团队</text
              ><textarea v-model="reportForm.d1_team" maxlength="500" placeholder="组长、成员及职责" />
            </label>
            <label class="form-field full"
              ><text>D2 问题描述</text
              ><textarea v-model="reportForm.d2_problem" placeholder="客户、产品、批次、不良现象、数量" />
            </label>
            <label class="form-field full"
              ><text>D3 临时遏制</text
              ><textarea v-model="reportForm.d3_containment" placeholder="库存隔离、客户筛选、临时返工" />
            </label>
            <label class="form-field full"
              ><text>D4 根本原因</text
              ><textarea v-model="reportForm.d4_root_cause" placeholder="人机料法环测及为什么分析" />
            </label>
            <label class="form-field full"
              ><text>D5 纠正措施</text
              ><textarea v-model="reportForm.d5_corrective" placeholder="永久纠正措施与责任计划" />
            </label>
            <label class="form-field full"
              ><text>D6 实施验证</text><textarea v-model="reportForm.d6_implement" placeholder="措施实施证据与效果数据" />
            </label>
            <label class="form-field full"
              ><text>D7 预防再发</text
              ><textarea v-model="reportForm.d7_prevent" placeholder="标准化、横向展开和系统防错" />
            </label>
            <label class="form-field full"
              ><text>D8 团队认可与关闭</text><textarea v-model="reportForm.d8_close" placeholder="关闭确认，关闭前必填" />
            </label>
          </view>

          <view v-if="dialogMode.startsWith('capa')" class="form-grid">
            <template v-if="dialogMode !== 'capa-verify'">
              <label class="form-field"
                ><text>来源类型</text
                ><select v-model="capaForm.source_type" @change="resetCapaSource">
                  <option value="NCR">NCR</option>
                  <option value="COMPLAINT">客诉</option>
                  <option value="8D">8D</option>
                  <option value="AUDIT">稽核</option>
                  <option value="OTHER">其他</option>
                </select></label
              >
              <SearchableRecordSelect
                v-if="capaSourceLookup && auth.hasPermission(capaSourceLookup.permission)"
                :key="capaForm.source_type"
                v-model="capaForm.source_id"
                label="来源单据"
                placeholder="按单号搜索"
                empty-label="不关联单据"
                :selected-label="capaSourceLabel"
                :search="searchCapaSources"
              />
              <label v-else class="form-field"
                ><text>来源记录 ID（可选）</text
                ><input v-model="capaForm.source_id" type="number" placeholder="手动关联记录"
              /></label>
              <label class="form-field full"
                ><text>问题描述 *</text
                ><textarea v-model="capaForm.problem_desc" maxlength="500" placeholder="需要纠正或预防的问题" />
              </label>
              <label class="form-field full"
                ><text>根本原因</text
                ><textarea v-model="capaForm.root_cause" maxlength="500" placeholder="提交验证前必填" />
              </label>
              <label class="form-field full"
                ><text>措施内容</text><textarea v-model="capaForm.action" maxlength="1000" placeholder="提交验证前必填" />
              </label>
              <label class="form-field"
                ><text>措施类型</text
                ><select v-model="capaForm.action_type">
                  <option value="1">纠正</option>
                  <option value="2">预防</option>
                </select></label
              >
              <label class="form-field"><text>责任人 ID</text><input v-model="capaForm.owner_id" type="number" /></label>
              <label class="form-field"><text>要求完成日期</text><input v-model="capaForm.due_date" type="date" /></label>
              <label class="form-field"
                ><text>实际完成日期</text><input v-model="capaForm.complete_date" type="date"
              /></label>
              <label class="form-field"
                ><text>保存状态</text
                ><select v-model="capaForm.status">
                  <option value="1">进行中</option>
                  <option value="2">提交验证</option>
                </select></label
              >
            </template>
            <template v-else>
              <view class="flow-note full"
                ><text>{{ current?.capa_no }}</text
                ><text>{{ current?.status_name }}</text
                ><text>{{ current?.owner_name }}</text></view
              >
              <label class="form-field full"
                ><text>效果验证结论</text
                ><select v-model="verifyForm.verify_result">
                  <option value="1">有效，关闭 CAPA</option>
                  <option value="2">无效，退回进行中重新分析</option>
                </select></label
              >
            </template>
          </view>

          <view v-if="dialogError" class="error">{{ dialogError }}</view>
        </view>
        <view class="modal-actions"
          ><button class="secondary" @click="dialogOpen = false">取消</button
          ><button
            class="primary"
            :disabled="dialogSaving"
            @click="
              dialogMode.startsWith('complaint')
                ? submitComplaint()
                : dialogMode.startsWith('8d')
                  ? submitReport()
                  : submitCapa()
            "
          >
            {{ dialogSaving ? '提交中' : '确认提交' }}
          </button></view
        >
      </view>
    </view>
    <view v-if="showTabs" class="tabs" role="navigation" aria-label="客诉与改进">
      <view
        v-for="tab in tabs"
        :key="tab.key"
        class="tab"
        :class="{ active: activeTab === tab.key }"
        :aria-current="activeTab === tab.key ? 'page' : undefined"
        @click="switchTab(tab.key)"
        >{{ tab.label }}</view
      >
    </view>
    <view v-if="error" class="error">{{ error }}</view>

    <view v-if="activeTab === 'complaint'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input
              v-model="complaintFilters.keyword"
              placeholder="客诉单号、投诉内容、回复"
              @confirm="searchComplaints"
          /></label>
          <label class="field"
            ><text>状态</text
            ><select v-model="complaintFilters.status">
              <option value="">全部</option>
              <option value="1">待处理</option>
              <option value="2">处理中</option>
              <option value="3">已回复</option>
              <option value="4">已关闭</option>
            </select></label
          >
          <label class="field"
            ><text>级别</text
            ><select v-model="complaintFilters.level">
              <option value="">全部</option>
              <option value="1">一般</option>
              <option value="2">重要</option>
              <option value="3">重大</option>
            </select></label
          >
          <label class="field"
            ><text>是否 8D</text
            ><select v-model="complaintFilters.need_8d">
              <option value="">全部</option>
              <option value="1">需要</option>
              <option value="0">不需要</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchComplaints">查询</button
          ><button v-if="auth.hasPermission('cmp:save')" class="primary" @click="openComplaintCreate">
            登记客诉
          </button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap" tabindex="0" role="region" aria-label="结果表格，可横向滚动">
          <table class="data-table complaint-table">
            <thead>
              <tr>
                <th>客诉单</th>
                <th>客户 / 产品</th>
                <th>投诉内容</th>
                <th>级别 / 数量</th>
                <th>状态</th>
                <th>8D</th>
                <th>CAPA</th>
                <th class="action-heading">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in complaints" :key="row.id">
                <td>
                  <view class="strong">{{ row.complaint_no }}</view><view class="sub"
                    >{{ row.complaint_date }} · {{ row.source || '未标记来源' }}</view
                  >
                </td>
                <td>
                  <view>{{ row.customer_name || '-' }}</view><view class="sub">{{
                    row.product_name || '未关联产品'
                  }}</view>
                </td>
                <td class="desc-cell">
                  {{ row.description || '-' }}
                  <view v-if="row.reply_content" class="sub">客户回复：{{ row.reply_content }}</view>
                  <view v-if="row.remark" class="sub">
                    {{ Number(row.status) >= 3 && !row.reply_content ? '历史备注／回复' : '备注' }}：{{ row.remark }}
                  </view>
                </td>
                <td>
                  <span
                    class="badge"
                    :class="Number(row.level) === 3 ? 'bad' : Number(row.level) === 2 ? 'warn' : ''"
                    >{{ row.level_name }}</span><view class="sub">影响 {{ row.qty_affected }}</view>
                </td>
                <td>
                  <span class="badge" :class="statusClass(row.status, 4)">{{ row.status_name }}</span><view class="sub">{{
                    row.handler_name || '-'
                  }}</view>
                </td>
                <td>
                  <view v-if="row.report_no" class="link-text" @click="openRelatedReport(row)">{{
                    row.report_no
                  }}</view><view v-if="row.report_no" class="sub">{{ reportStatus(row.report_status) }}</view
                  ><view v-else class="muted">{{ Number(row.need_8d) === 1 ? '待生成' : '不需要' }}</view>
                </td>
                <td>
                  <view v-for="capa in row.capas" :key="capa.id" class="sub strong"
                    >{{ capa.capa_no }} · {{ capaStatus(capa.status) }}</view
                  ><view v-if="!row.capas?.length" class="muted">未关联</view>
                </td>
                <td class="actions">
                  <button
                    v-if="auth.hasPermission('cmp:save') && row.can_edit"
                    class="small secondary"
                    @click="openComplaintEdit(row)"
                  >
                    编辑
                  </button>
                  <button
                    v-if="auth.hasPermission('cmp:reply') && row.can_reply"
                    class="small primary"
                    @click="openComplaintReply(row)"
                  >
                    {{ Number(row.status) === 3 ? '关闭客诉' : '回复' }}
                  </button>
                  <button
                    v-if="auth.hasPermission('d8:save') && !row.report_no && Number(row.need_8d) === 1"
                    class="small"
                    @click="openReportCreateFromComplaint(row)"
                  >
                    建 8D
                  </button>
                  <button
                    v-if="auth.hasPermission('capa:save')"
                    class="small secondary"
                    @click="openCapaCreate('COMPLAINT', row.id, row.complaint_no)"
                  >
                    建 CAPA
                  </button>
                </td>
              </tr>
              <tr v-if="!complaints.length">
                <td colspan="8" class="empty">{{ loading ? '正在加载' : '暂无客诉数据' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ complaintPage }} / {{ complaintPages }} 页，共 {{ complaintTotal }} 条</text
          ><view class="pager-actions"
            ><button class="secondary small" :disabled="complaintPage <= 1" @click="goComplaintPage(complaintPage - 1)">
              上一页</button
            ><button
              class="secondary small"
              :disabled="complaintPage >= complaintPages"
              @click="goComplaintPage(complaintPage + 1)"
            >
              下一页
            </button></view
          ></view
        >
      </view>
    </view>

    <view v-if="activeTab === '8d'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input v-model="reportFilters.keyword" placeholder="8D编号、D1-D5内容" @confirm="searchReports"
          /></label>
          <label class="field"
            ><text>状态</text
            ><select v-model="reportFilters.status">
              <option value="">全部</option>
              <option value="1">进行中</option>
              <option value="2">待审核</option>
              <option value="3">已关闭</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchReports">查询</button
          ><button v-if="auth.hasPermission('d8:save')" class="primary" @click="openReportCreate">新建 8D</button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap" tabindex="0" role="region" aria-label="结果表格，可横向滚动">
          <table class="data-table report-table">
            <thead>
              <tr>
                <th>8D 报告</th>
                <th>关联客诉</th>
                <th>D2 问题</th>
                <th>D4 根因</th>
                <th>负责人 / 期限</th>
                <th>状态</th>
                <th class="action-heading">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in reports" :key="row.id">
                <td>
                  <view class="strong">{{ row.report_no }}</view><view class="sub"
                    >{{ row.customer_name || '-' }} · {{ row.product_name || '-' }}</view
                  >
                </td>
                <td>
                  <view>{{ row.complaint_no || '独立 8D' }}</view><view class="sub"
                    >ID {{ row.complaint_id || '-' }}</view
                  >
                </td>
                <td class="desc-cell">{{ row.d2_problem || '-' }}</td>
                <td class="desc-cell">
                  {{ row.d4_root_cause || '尚未分析' }}<view class="sub">D7：{{ row.d7_prevent || '尚未展开' }}</view>
                </td>
                <td>
                  {{ row.owner_name || '-' }}<view class="sub">截止 {{ row.due_date || '-' }}</view>
                </td>
                <td>
                  <span class="badge" :class="statusClass(row.status)">{{ row.status_name }}</span>
                </td>
                <td class="actions">
                  <button
                    v-if="auth.hasPermission('d8:save') && row.can_save"
                    class="small secondary"
                    @click="openReportEdit(row)"
                  >
                    编辑 D1-D8
                  </button>
                  <button
                    v-if="auth.hasPermission('d8:submit') && row.can_submit_review"
                    class="small primary"
                    @click="submitReportState(row, 2)"
                  >
                    提交审核
                  </button>
                  <button
                    v-if="auth.hasPermission('d8:submit') && row.can_close"
                    class="small success"
                    @click="submitReportState(row, 3)"
                  >
                    关闭 8D
                  </button>
                  <button
                    v-if="auth.hasPermission('capa:save')"
                    class="small secondary"
                    @click="openCapaCreate('8D', row.id, row.report_no)"
                  >
                    建 CAPA
                  </button>
                </td>
              </tr>
              <tr v-if="!reports.length">
                <td colspan="7" class="empty">{{ loading ? '正在加载' : '暂无 8D 报告' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ reportPage }} / {{ reportPages }} 页，共 {{ reportTotal }} 条</text
          ><view class="pager-actions"
            ><button class="secondary small" :disabled="reportPage <= 1" @click="goReportPage(reportPage - 1)">
              上一页</button
            ><button
              class="secondary small"
              :disabled="reportPage >= reportPages"
              @click="goReportPage(reportPage + 1)"
            >
              下一页
            </button></view
          ></view
        >
      </view>
    </view>

    <view v-if="activeTab === 'capa'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input v-model="capaFilters.keyword" placeholder="CAPA编号、问题、根因或措施" @confirm="searchCapas"
          /></label>
          <label class="field"
            ><text>来源</text
            ><select v-model="capaFilters.source_type">
              <option value="">全部</option>
              <option value="NCR">NCR</option>
              <option value="COMPLAINT">客诉</option>
              <option value="8D">8D</option>
              <option value="AUDIT">稽核</option>
              <option value="OTHER">其他</option>
            </select></label
          >
          <label class="field"
            ><text>状态</text
            ><select v-model="capaFilters.status">
              <option value="">全部</option>
              <option value="1">进行中</option>
              <option value="2">待验证</option>
              <option value="3">已关闭</option>
            </select></label
          >
          <label class="field"
            ><text>验证结果</text
            ><select v-model="capaFilters.verify_result">
              <option value="">全部</option>
              <option value="1">有效</option>
              <option value="2">无效</option>
              <option value="3">待验证</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchCapas">查询</button
          ><button v-if="auth.hasPermission('capa:save')" class="primary" @click="openCapaCreate()">
            新建 CAPA
          </button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap" tabindex="0" role="region" aria-label="结果表格，可横向滚动">
          <table class="data-table capa-table">
            <thead>
              <tr>
                <th>CAPA / 来源</th>
                <th>问题</th>
                <th>根因与措施</th>
                <th>责任人</th>
                <th>期限</th>
                <th>状态 / 验证</th>
                <th class="action-heading">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in capas" :key="row.id">
                <td>
                  <view class="strong">{{ row.capa_no }}</view><view class="sub"
                    >{{ row.source_type }} · {{ row.source_no || row.source_id || '-' }}</view
                  >
                </td>
                <td class="desc-cell">
                  {{ row.problem_desc
                  }}<view v-if="row.source_problem" class="sub">来源：{{ row.source_problem }}</view>
                </td>
                <td class="desc-cell">
                  <view>根因：{{ row.root_cause || '-' }}</view
                  ><view class="sub">措施：{{ row.action || '-' }}</view
                  ><view class="sub">{{ Number(row.action_type) === 2 ? '预防' : '纠正' }}</view>
                </td>
                <td>
                  {{ row.owner_name || '-' }}<view class="sub">{{ row.dept_name || '-' }}</view>
                </td>
                <td>
                  {{ row.due_date || '-' }}<view class="sub">完成 {{ row.complete_date || '-' }}</view>
                </td>
                <td>
                  <span class="badge" :class="statusClass(row.status)">{{ row.status_name }}</span><view class="sub"
                    >{{ row.verify_name || '未验证'
                    }}<text v-if="row.verify_by_name"> · {{ row.verify_by_name }}</text></view
                  >
                </td>
                <td class="actions">
                  <button
                    v-if="auth.hasPermission('capa:save') && row.can_edit"
                    class="small secondary"
                    @click="openCapaEdit(row)"
                  >
                    编辑
                  </button>
                  <button
                    v-if="auth.hasPermission('capa:verify') && row.can_verify"
                    class="small primary"
                    @click="openCapaVerify(row)"
                  >
                    效果验证
                  </button>
                </td>
              </tr>
              <tr v-if="!capas.length">
                <td colspan="7" class="empty">{{ loading ? '正在加载' : '暂无 CAPA 数据' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ capaPage }} / {{ capaPages }} 页，共 {{ capaTotal }} 条</text
          ><view class="pager-actions"
            ><button class="secondary small" :disabled="capaPage <= 1" @click="goCapaPage(capaPage - 1)">上一页</button
            ><button class="secondary small" :disabled="capaPage >= capaPages" @click="goCapaPage(capaPage + 1)">
              下一页
            </button></view
          ></view
        >
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.module-head {
  display: flex;
  justify-content: space-between;
  gap: 24px;
  align-items: center;
  margin-bottom: 18px;
  padding: 24px;
  border-radius: 16px;
  color: #fff;
  background: radial-gradient(circle at 78% 15%, #4767c7 0, transparent 30%), linear-gradient(120deg, #111b32, #343f72);
}
.eyebrow {
  color: #bac8f8;
  font-size: 11px;
  letter-spacing: 1.6px;
}
.module-title {
  margin: 8px 0;
  font-size: 25px;
  font-weight: 750;
}
.module-sub {
  color: #d9dff4;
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
  color: #dfe4f7;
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
  background: #e7ecf8;
  color: #52627a;
  cursor: pointer;
}
.tab.active {
  background: #3d55b4;
  color: #fff;
  box-shadow: 0 5px 16px rgba(61, 85, 180, 0.22);
}
.panel {
  background: #fff;
  border: 1px solid #e9edf4;
  border-radius: 12px;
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
  grid-template-columns: 2fr repeat(3, 1fr);
  gap: 12px;
}
.field,
.form-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  color: #52627a;
  font-size: 12px;
}
.field input,
.field select,
.form-field input,
.form-field select,
.form-field textarea {
  width: 100%;
  box-sizing: border-box;
  border: 1px solid #dce2eb;
  border-radius: 7px;
  padding: 8px 9px;
  background: #fff;
  color: #1d2b44;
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
.complaint-table {
  min-width: 1460px;
}
.report-table {
  min-width: 1380px;
}
.capa-table {
  min-width: 1420px;
}
.data-table th {
  padding: 10px;
  text-align: left;
  background: #f7f9fc;
  color: #64748b;
  font-weight: 600;
  white-space: nowrap;
}
.data-table td {
  padding: 12px 10px;
  border-top: 1px solid #edf0f5;
  vertical-align: top;
  color: #344256;
}
.desc-cell {
  max-width: 280px;
}
.strong {
  font-weight: 650;
  color: #1d2b44;
}
.sub {
  color: #7a8699;
  font-size: 12px;
  margin-top: 3px;
}
.muted {
  color: #8893a4;
  font-size: 12px;
}
.link-text {
  color: #3152c3;
  cursor: pointer;
  font-weight: 650;
}
.badge {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 12px;
  background: #eef4ff;
  color: #1769e0;
}
.badge.wait {
  background: #fff7e6;
  color: #b66a00;
}
.badge.review {
  background: #eef4ff;
  color: #3152c3;
}
.badge.closed {
  background: #e8f8ef;
  color: #16864b;
}
.badge.bad {
  background: #fff0f0;
  color: #c73535;
}
.badge.warn {
  background: #fff7e6;
  color: #b66a00;
}
.actions {
  min-width: 120px;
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
  color: #64748b;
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
  background: #fff0f0;
  color: #c73535;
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
  width: min(900px, 96vw);
  max-height: 92vh;
  overflow-y: auto;
  padding: 22px;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 24px 80px rgba(8, 20, 35, 0.28);
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  color: #1d2b44;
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
.form-field textarea {
  min-height: 78px;
  resize: vertical;
}
.d8-grid .form-field textarea {
  min-height: 68px;
}
.check-field {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  gap: 8px;
  color: #4c5b72;
}
.check-field input {
  width: auto;
}
.flow-note {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 18px;
  padding: 10px 12px;
  border-radius: 8px;
  background: #f0f3ff;
  color: #46548a;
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
  background: #3d55b4;
}
button.success {
  color: #fff;
  background: #16864b;
}
button.secondary {
  color: #4c5b72;
  background: #eef1f6;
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
.module-head {
  padding: clamp(14px, 2.5vw, 24px);
  color: var(--qms-ink);
  --qms-module-background: linear-gradient(115deg, #fff 35%, #e8f2ff);
  --qms-module-ink: var(--qms-ink);
  background: var(--qms-module-background);
  border: 1px solid var(--qms-border);
  gap: 14px;
}
.module-title {
  margin: 0 0 6px;
  font-size: clamp(21px, 3vw, 27px);
}
.module-sub,
.stat-label {
  color: var(--qms-muted);
}
.head-stats {
  flex-wrap: wrap;
  gap: 6px;
}
.head-stat {
  min-width: 0;
  padding: 8px 10px;
  background: #fff;
  border: 1px solid var(--qms-border);
  text-align: left;
}
.stat-number {
  color: var(--qms-accent);
  font-size: 22px;
  font-variant-numeric: tabular-nums;
}
.tab {
  background: #fff;
  border: 1px solid var(--qms-border);
  white-space: nowrap;
}
.tab.active,
button.primary {
  background: var(--qms-accent);
  color: #fff;
  box-shadow: none;
}
.panel,
.field input,
.field select,
.form-field input,
.form-field textarea,
.form-field select {
  border-color: var(--qms-border);
}
.field,
.form-field {
  min-width: 0;
  font-size: 13px;
  font-weight: 600;
}
.field input,
.field select,
.form-field input,
.form-field select {
  min-height: 36px;
}
.table-panel {
  padding: 0;
  overflow: hidden;
}
.table-wrap {
  max-height: 55vh;
  overflow: auto;
}
.data-table {
  border-collapse: separate;
  border-spacing: 0;
}
.complaint-table {
  min-width: 1040px;
}
.report-table,
.capa-table {
  min-width: 960px;
}
.data-table th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: #edf3fa;
}
.data-table td,
.data-table th {
  padding: 10px 12px;
}
.data-table td {
  background: #fff;
}
.data-table tbody tr:nth-child(even) td {
  background: #f8fafd;
}
.data-table tbody tr:hover td {
  background: #eff6ff;
}
.desc-cell {
  overflow-wrap: anywhere;
  line-height: 1.5;
}
.sub,
.muted {
  color: var(--qms-muted);
}
.data-table .actions,
.data-table .action-heading {
  position: sticky;
  right: 0;
  min-width: 98px;
  width: 114px;
  box-shadow: -1px 0 var(--qms-border), -5px 0 8px rgb(24 42 66 / 6%);
}
.data-table .actions {
  z-index: 1;
}
.data-table .action-heading {
  z-index: 3;
}
.actions button {
  display: block;
  width: 100%;
  margin-inline: 0;
  white-space: nowrap;
}
.pager {
  padding: 10px 12px;
  margin: 0;
  border-top: 1px solid var(--qms-border);
  flex-wrap: wrap;
}
.badge {
  white-space: nowrap;
  font-weight: 600;
}
.badge.wait,
.badge.warn {
  color: #895100;
}
.badge.closed {
  color: #11653b;
}
.badge.replied {
  color: #684497;
  background: #f2eafd;
}
button {
  font-size: 14px;
  line-height: 1.35;
}
button::after {
  border: 0;
}
button:focus-visible,
.table-wrap:focus-visible,
.field:focus-within,
.form-field:focus-within {
  outline: 2px solid var(--qms-accent);
  outline-offset: -2px;
}
.modal-card {
  display: flex;
  flex-direction: column;
  max-height: min(90vh, 90dvh);
  min-width: 0;
  padding: 0;
  overflow: hidden;
}
.modal-title {
  margin: 0;
  padding: 14px 18px;
  border-bottom: 1px solid var(--qms-border);
  flex-shrink: 0;
}
.modal-body {
  min-height: 0;
  overflow: auto;
  overscroll-behavior: contain;
  padding: 16px 18px;
}
.modal-actions {
  margin: 0;
  padding: 12px 18px;
  border-top: 1px solid var(--qms-border);
  flex-shrink: 0;
}
@media (max-width: 540px) {
  .filter-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .wide-field {
    grid-column: 1 / -1;
  }
  .table-wrap {
    max-height: none;
  }
  .data-table .action-heading,
  .data-table .actions {
    position: static;
    box-shadow: none;
  }
  .modal-mask {
    padding: 8px;
  }
}
</style>
