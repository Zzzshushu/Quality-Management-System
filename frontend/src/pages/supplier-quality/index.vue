<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { supplierAssessApi, supplierImproveApi } from '../../api/m12';
import { baseDataApi } from '../../api/base';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const activeTab = ref('assess');
const loading = ref(false);
const error = ref('');
const pageSize = 20;

const assessments = ref([]);
const assessTotal = ref(0);
const assessPage = ref(1);
const assessFilters = reactive({ keyword: '', period: '', grade: '', supplier_id: '' });

const improvements = ref([]);
const improveTotal = ref(0);
const improvePage = ref(1);
const improveFilters = reactive({ keyword: '', source_type: '', status: '', supplier_id: '' });

const suppliers = ref([]);
const dialogOpen = ref(false);
const dialogMode = ref('assess-create');
const dialogSaving = ref(false);
const dialogError = ref('');
const current = ref(null);
const assessForm = reactive(emptyAssess());
const improveForm = reactive(emptyImprove());
const actionForm = reactive({ id: null, action: '', reply_content: '', verify_result: 1 });

const sourceOptions = [
  { value: 'INCOMING', label: '来料不良' },
  { value: 'COMPLAINT', label: '客诉' },
  { value: 'ASSESS', label: '考核' }
];

const tabs = computed(() =>
  [
    { key: 'assess', label: '绩效考核', visible: auth.hasPermission('sup:assess:list') },
    { key: 'improve', label: '整改闭环', visible: auth.hasPermission('sup:improve:list') }
  ].filter((item) => item.visible)
);

const assessPages = computed(() => Math.max(1, Math.ceil(assessTotal.value / pageSize)));
const improvePages = computed(() => Math.max(1, Math.ceil(improveTotal.value / pageSize)));
const lowGradeCount = computed(() => assessments.value.filter((row) => row.is_low_grade).length);
const pendingReplyCount = computed(() => improvements.value.filter((row) => Number(row.status) === 1).length);
const pendingVerifyCount = computed(() => improvements.value.filter((row) => Number(row.status) === 2).length);
const overdueCount = computed(() => improvements.value.filter((row) => row.is_overdue).length);
const canSaveAssess = computed(() => auth.hasPermission('sup:assess:save'));
const canHandleImprove = computed(() => auth.hasPermission('sup:improve:verify'));
const dialogTitle = computed(
  () =>
    ({
      'assess-create': '新建供应商考核',
      'assess-edit': `编辑考核 · ${current.value?.assess_no || ''}`,
      'improve-create': '新增供应商整改单',
      reply: `供应商回复 · ${current.value?.improve_no || ''}`,
      verify: `整改效果验证 · ${current.value?.improve_no || ''}`
    })[dialogMode.value] || '供应商质量'
);

function currentMonth() {
  return new Date().toISOString().slice(0, 7);
}

function localDate() {
  const date = new Date();
  const pad = (value) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function emptyAssess() {
  return {
    id: null,
    assess_no: '',
    supplier_id: '',
    period: currentMonth(),
    quality_score: 80,
    deliver_score: 80,
    service_score: 80,
    assess_date: localDate(),
    assessor_id: auth.user?.id || '',
    remark: ''
  };
}

function emptyImprove() {
  return {
    supplier_id: '',
    source_type: 'INCOMING',
    source_id: '',
    problem: '',
    require_desc: '',
    deadline: localDate()
  };
}

function gradeClass(grade) {
  return `grade-${String(grade || '').toLowerCase()}`;
}

function statusClass(status) {
  return { 1: 'wait', 2: 'review', 3: 'closed' }[Number(status)] || '';
}

function deadlineClass(status) {
  return { OVERDUE: 'bad', DUE_SOON: 'warn', NORMAL: 'closed', CLOSED: 'muted-badge' }[status] || 'muted-badge';
}

function deadlineText(row) {
  if (row.deadline_status === 'OVERDUE') return `逾期 ${Math.abs(Number(row.days_remaining || 0))} 天`;
  if (row.deadline_status === 'DUE_SOON') return `剩余 ${row.days_remaining} 天`;
  if (row.deadline_status === 'CLOSED') return '已关闭';
  if (row.deadline_status === 'NORMAL') return `剩余 ${row.days_remaining} 天`;
  return '未设置截止日期';
}

async function loadAssessments() {
  if (!auth.hasPermission('sup:assess:list')) return;
  try {
    const result = await supplierAssessApi.list({ page: assessPage.value, page_size: pageSize, ...assessFilters });
    assessments.value = result.list || [];
    assessTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadImprovements() {
  if (!auth.hasPermission('sup:improve:list')) return;
  try {
    const result = await supplierImproveApi.list({ page: improvePage.value, page_size: pageSize, ...improveFilters });
    improvements.value = result.list || [];
    improveTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadOptions() {
  if (!auth.hasPermission('base:supplier:list')) return;
  try {
    const result = await baseDataApi.list('supplier', { page: 1, page_size: 200, status: 1 });
    suppliers.value = result.list || [];
  } catch {
    suppliers.value = [];
  }
}

async function loadAll() {
  loading.value = true;
  error.value = '';
  await Promise.all([loadAssessments(), loadImprovements(), loadOptions()]);
  loading.value = false;
}

function searchAssessments() {
  assessPage.value = 1;
  loadAssessments();
}

function resetAssessFilters() {
  Object.assign(assessFilters, { keyword: '', period: '', grade: '', supplier_id: '' });
  searchAssessments();
}

function searchImprovements() {
  improvePage.value = 1;
  loadImprovements();
}

function resetImproveFilters() {
  Object.assign(improveFilters, { keyword: '', source_type: '', status: '', supplier_id: '' });
  searchImprovements();
}

function goAssessPage(target) {
  if (target < 1 || target > assessPages.value) return;
  assessPage.value = target;
  loadAssessments();
}

function goImprovePage(target) {
  if (target < 1 || target > improvePages.value) return;
  improvePage.value = target;
  loadImprovements();
}

function switchTab(tab) {
  if (tabs.value.some((item) => item.key === tab)) activeTab.value = tab;
}

function openAssessCreate() {
  current.value = null;
  dialogMode.value = 'assess-create';
  dialogError.value = '';
  Object.assign(assessForm, emptyAssess());
  dialogOpen.value = true;
}

function openAssessEdit(row) {
  current.value = row;
  dialogMode.value = 'assess-edit';
  dialogError.value = '';
  Object.assign(assessForm, {
    id: row.id,
    assess_no: row.assess_no,
    supplier_id: row.supplier_id,
    period: row.period,
    quality_score: Number(row.quality_score || 0),
    deliver_score: Number(row.deliver_score || 0),
    service_score: Number(row.service_score || 0),
    assess_date: row.assess_date || localDate(),
    assessor_id: row.assessor_id || auth.user?.id || '',
    remark: row.remark || ''
  });
  dialogOpen.value = true;
}

function openImproveCreate() {
  current.value = null;
  dialogMode.value = 'improve-create';
  dialogError.value = '';
  Object.assign(improveForm, emptyImprove());
  dialogOpen.value = true;
}

function openReply(row) {
  current.value = row;
  dialogMode.value = 'reply';
  dialogError.value = '';
  Object.assign(actionForm, { id: row.id, action: 'reply', reply_content: '', verify_result: 1 });
  dialogOpen.value = true;
}

function openVerify(row) {
  current.value = row;
  dialogMode.value = 'verify';
  dialogError.value = '';
  Object.assign(actionForm, { id: row.id, action: 'verify', reply_content: '', verify_result: 1 });
  dialogOpen.value = true;
}

function idOrUndefined(value) {
  const id = Number(value);
  return id > 0 ? id : undefined;
}

async function submitDialog() {
  dialogError.value = '';
  dialogSaving.value = true;
  try {
    if (dialogMode.value === 'assess-create' || dialogMode.value === 'assess-edit') {
      await supplierAssessApi.save({
        id: assessForm.id || undefined,
        assess_no: assessForm.assess_no.trim() || undefined,
        supplier_id: idOrUndefined(assessForm.supplier_id),
        period: assessForm.period,
        quality_score: Number(assessForm.quality_score),
        deliver_score: Number(assessForm.deliver_score),
        service_score: Number(assessForm.service_score),
        assess_date: assessForm.assess_date,
        assessor_id: idOrUndefined(assessForm.assessor_id),
        remark: assessForm.remark
      });
      uni.showToast({ title: '考核已保存', icon: 'success' });
      await Promise.all([loadAssessments(), loadImprovements()]);
    } else if (dialogMode.value === 'improve-create') {
      await supplierImproveApi.verify({
        action: 'create',
        supplier_id: idOrUndefined(improveForm.supplier_id),
        source_type: improveForm.source_type,
        source_id: idOrUndefined(improveForm.source_id),
        problem: improveForm.problem,
        require_desc: improveForm.require_desc,
        deadline: improveForm.deadline || undefined
      });
      uni.showToast({ title: '整改单已创建', icon: 'success' });
      await Promise.all([loadImprovements(), loadAssessments()]);
    } else {
      await supplierImproveApi.verify({
        id: actionForm.id,
        action: actionForm.action,
        reply_content: actionForm.action === 'reply' ? actionForm.reply_content : undefined,
        verify_result: actionForm.action === 'verify' ? Number(actionForm.verify_result) : undefined
      });
      uni.showToast({ title: dialogMode.value === 'reply' ? '回复已提交' : '验证已完成', icon: 'success' });
      await Promise.all([loadImprovements(), loadAssessments()]);
    }
    dialogOpen.value = false;
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

onMounted(loadAll);
</script>

<template>
  <AppShell class="supplier-workspace quality-detail">
    <view class="supplier-page">
      <view class="module-head">
        <view>
          <view class="eyebrow">SUPPLIER QUALITY MANAGEMENT</view>
          <view class="module-title">供应商质量管理</view>
          <view class="module-sub">绩效评分、等级预警、整改回复与效果验证统一闭环</view>
        </view>
        <view class="head-stats">
          <view class="head-stat"
            ><text class="stat-number">{{ lowGradeCount }}</text
            ><text class="stat-label">本页 D 级</text></view
          >
          <view class="head-stat"
            ><text class="stat-number">{{ pendingReplyCount }}</text
            ><text class="stat-label">待回复</text></view
          >
          <view class="head-stat"
            ><text class="stat-number">{{ pendingVerifyCount }}</text
            ><text class="stat-label">待验证</text></view
          >
          <view class="head-stat"
            ><text class="stat-number">{{ overdueCount }}</text
            ><text class="stat-label">逾期整改</text></view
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

      <template v-if="activeTab === 'assess'">
        <view class="toolbar-panel panel">
          <view class="filter-grid">
            <label class="field"
              ><text>关键字</text
              ><input
                v-model="assessFilters.keyword"
                placeholder="考核单号、周期或备注"
                @keyup.enter="searchAssessments"
            /></label>
            <label class="field"
              ><text>考核周期</text><input v-model="assessFilters.period" placeholder="YYYY-MM"
            /></label>
            <label class="field"
              ><text>等级</text
              ><select v-model="assessFilters.grade">
                <option value="">全部等级</option>
                <option value="A">A</option>
                <option value="B">B</option>
                <option value="C">C</option>
                <option value="D">D</option>
              </select></label
            >
            <label class="field"
              ><text>供应商</text
              ><select v-if="suppliers.length" v-model="assessFilters.supplier_id">
                <option value="">全部供应商</option>
                <option v-for="item in suppliers" :key="item.id" :value="item.id">
                  {{ item.supplier_name }}
                </option></select
              ><input v-else v-model="assessFilters.supplier_id" placeholder="供应商 ID"
            /></label>
          </view>
          <view class="toolbar-actions"
            ><button class="secondary" @click="resetAssessFilters">重置</button
            ><button class="primary" @click="searchAssessments">查询</button
            ><button v-if="canSaveAssess" class="create-button" @click="openAssessCreate">新建考核</button></view
          >
        </view>

        <view class="table-panel panel">
          <view class="table-heading"
            ><view
              ><view class="section-title">供应商绩效考核</view
              ><view class="section-sub">总分 = 质量 50% + 交付 30% + 服务 20%；A≥90、B≥80、C≥70、D&lt;70</view></view
            ><view class="record-count">共 {{ assessTotal }} 条</view></view
          >
          <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
            ><table class="data-table assess-table">
              <thead>
                <tr>
                  <th>考核单</th>
                  <th>供应商</th>
                  <th>周期</th>
                  <th>质量</th>
                  <th>交付</th>
                  <th>服务</th>
                  <th>总分 / 等级</th>
                  <th>整改</th>
                  <th>考核信息</th>
                  <th class="workspace-row-operations">操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in assessments" :key="row.id">
                  <td>
                    <view class="strong">{{ row.assess_no }}</view><view v-if="row.remark" class="sub remark-text">{{
                      row.remark
                    }}</view>
                  </td>
                  <td>
                    <view>{{ row.supplier_name || '-' }}</view><view class="sub">{{ row.supplier_code || '-' }}</view>
                  </td>
                  <td>{{ row.period }}</td>
                  <td>{{ row.quality_score }}</td>
                  <td>{{ row.deliver_score }}</td>
                  <td>{{ row.service_score }}</td>
                  <td>
                    <view class="score-block"
                      ><text class="total-score">{{ row.total_score }}</text
                      ><text class="grade-badge" :class="gradeClass(row.grade)">{{ row.grade }}</text></view
                    >
                  </td>
                  <td>
                    <view v-if="row.improvement_no">{{ row.improvement_no }}</view><view
                      v-if="row.improvement_no"
                      class="sub"
                      >{{
                        Number(row.improvement_status) === 1
                          ? '待回复'
                          : Number(row.improvement_status) === 2
                            ? '待验证'
                            : '已关闭'
                      }}</view
                    ><view v-else class="muted">无需整改</view>
                  </td>
                  <td>
                    <view>{{ row.assess_date || '-' }}</view><view class="sub">{{ row.assessor_name || '-' }}</view>
                  </td>
                  <td class="actions">
                    <button v-if="canSaveAssess" class="small secondary" @click="openAssessEdit(row)">编辑评分</button
                    ><view v-else class="muted">仅查看</view>
                  </td>
                </tr>
                <tr v-if="!loading && !assessments.length">
                  <td colspan="10" class="empty">暂无供应商考核记录</td>
                </tr>
                <tr v-if="loading">
                  <td colspan="10" class="empty">正在加载...</td>
                </tr>
              </tbody>
            </table></view
          >
          <view class="pager"
            ><text>第 {{ assessPage }} / {{ assessPages }} 页</text
            ><view class="pager-actions"
              ><button class="secondary small" :disabled="assessPage <= 1" @click="goAssessPage(assessPage - 1)">
                上一页</button
              ><button
                class="secondary small"
                :disabled="assessPage >= assessPages"
                @click="goAssessPage(assessPage + 1)"
              >
                下一页
              </button></view
            ></view
          >
        </view>
      </template>

      <template v-else>
        <view class="toolbar-panel panel">
          <view class="filter-grid improve-filter-grid">
            <label class="field"
              ><text>关键字</text
              ><input
                v-model="improveFilters.keyword"
                placeholder="整改单、问题、要求或回复"
                @keyup.enter="searchImprovements"
            /></label>
            <label class="field"
              ><text>来源</text
              ><select v-model="improveFilters.source_type">
                <option value="">全部来源</option>
                <option v-for="item in sourceOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
              </select></label
            >
            <label class="field"
              ><text>状态</text
              ><select v-model="improveFilters.status">
                <option value="">全部状态</option>
                <option value="1">待回复</option>
                <option value="2">待验证</option>
                <option value="3">已关闭</option>
              </select></label
            >
            <label class="field"
              ><text>供应商</text
              ><select v-if="suppliers.length" v-model="improveFilters.supplier_id">
                <option value="">全部供应商</option>
                <option v-for="item in suppliers" :key="item.id" :value="item.id">
                  {{ item.supplier_name }}
                </option></select
              ><input v-else v-model="improveFilters.supplier_id" placeholder="供应商 ID"
            /></label>
          </view>
          <view class="toolbar-actions"
            ><button class="secondary" @click="resetImproveFilters">重置</button
            ><button class="primary" @click="searchImprovements">查询</button
            ><button v-if="canHandleImprove" class="create-button" @click="openImproveCreate">新增整改</button></view
          >
        </view>

        <view class="table-panel panel">
          <view class="table-heading"
            ><view
              ><view class="section-title">供应商整改闭环</view
              ><view class="section-sub">待回复 → 待验证 → 已关闭；验证无效退回待回复</view></view
            ><view class="record-count">共 {{ improveTotal }} 条</view></view
          >
          <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
            ><table class="data-table improve-table">
              <thead>
                <tr>
                  <th>整改单</th>
                  <th>供应商</th>
                  <th>来源</th>
                  <th>问题与要求</th>
                  <th>截止日期</th>
                  <th>供应商回复</th>
                  <th>状态</th>
                  <th class="workspace-row-operations">操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in improvements" :key="row.id">
                  <td>
                    <view class="strong">{{ row.improve_no }}</view><view
                      v-if="row.verify_name && (Number(row.status) !== 1 || Number(row.verify_result) === 2)"
                      class="sub"
                      >{{ row.verify_name }}</view
                    >
                  </td>
                  <td>
                    <view>{{ row.supplier_name || '-' }}</view><view class="sub">{{ row.supplier_code || '-' }}</view>
                  </td>
                  <td>
                    <view>{{ row.source_type_label }}</view><view class="sub">{{
                      row.source_no || (row.source_id ? `ID ${row.source_id}` : '-')
                    }}</view>
                  </td>
                  <td class="problem-cell">
                    <view class="strong">{{ row.problem || '-' }}</view><view class="sub require-text">{{
                      row.require_desc || '-'
                    }}</view>
                  </td>
                  <td>
                    <view>{{ row.deadline || '-' }}</view><view class="sub"
                      ><text class="badge" :class="deadlineClass(row.deadline_status)">{{
                        deadlineText(row)
                      }}</text></view
                    >
                  </td>
                  <td class="reply-cell">{{ row.reply_content || '等待供应商回复' }}</td>
                  <td>
                    <text class="badge" :class="statusClass(row.status)">{{ row.status_name }}</text>
                  </td>
                  <td class="actions">
                    <button v-if="canHandleImprove && row.can_reply" class="small primary" @click="openReply(row)">
                      提交回复
                    </button>
                    <button v-if="canHandleImprove && row.can_verify" class="small success" @click="openVerify(row)">
                      效果验证
                    </button>
                    <view v-if="!row.can_reply && !row.can_verify" class="muted">流程已闭环</view>
                  </td>
                </tr>
                <tr v-if="!loading && !improvements.length">
                  <td colspan="8" class="empty">暂无供应商整改记录</td>
                </tr>
                <tr v-if="loading">
                  <td colspan="8" class="empty">正在加载...</td>
                </tr>
              </tbody>
            </table></view
          >
          <view class="pager"
            ><text>第 {{ improvePage }} / {{ improvePages }} 页</text
            ><view class="pager-actions"
              ><button class="secondary small" :disabled="improvePage <= 1" @click="goImprovePage(improvePage - 1)">
                上一页</button
              ><button
                class="secondary small"
                :disabled="improvePage >= improvePages"
                @click="goImprovePage(improvePage + 1)"
              >
                下一页
              </button></view
            ></view
          >
        </view>
      </template>

      <view v-if="dialogOpen" class="modal-mask" @click.self="dialogOpen = false"
        ><view class="modal-card workspace-dialog">
          <view class="modal-title">{{ dialogTitle }}</view><view class="workspace-dialog-body">
          <view v-if="dialogError" class="dialog-error">{{ dialogError }}</view>

          <template v-if="dialogMode === 'assess-create' || dialogMode === 'assess-edit'">
            <view class="flow-note">总分由服务端计算：质量 50% + 交付 30% + 服务 20%。D 级自动生成整改单。</view>
            <view class="form-grid">
              <label class="form-field"
                ><text>考核单号</text><input v-model="assessForm.assess_no" placeholder="留空按 SA 编码规则生成"
              /></label>
              <label class="form-field"
                ><text>供应商 *</text
                ><select v-if="suppliers.length" v-model="assessForm.supplier_id">
                  <option value="">请选择供应商</option>
                  <option v-for="item in suppliers" :key="item.id" :value="item.id">
                    {{ item.supplier_code }} · {{ item.supplier_name }}
                  </option></select
                ><input v-else v-model="assessForm.supplier_id" type="number" placeholder="供应商 ID"
              /></label>
              <label class="form-field"
                ><text>考核周期 *</text><input v-model="assessForm.period" placeholder="YYYY-MM" maxlength="7"
              /></label>
              <label class="form-field"
                ><text>考核日期</text><input v-model="assessForm.assess_date" type="date"
              /></label>
              <label class="form-field"
                ><text>质量得分（50%）</text
                ><input v-model="assessForm.quality_score" type="number" min="0" max="100" step="0.01"
              /></label>
              <label class="form-field"
                ><text>交付得分（30%）</text
                ><input v-model="assessForm.deliver_score" type="number" min="0" max="100" step="0.01"
              /></label>
              <label class="form-field"
                ><text>服务得分（20%）</text
                ><input v-model="assessForm.service_score" type="number" min="0" max="100" step="0.01"
              /></label>
              <label class="form-field"><text>考核人</text><input :value="auth.displayName" disabled /></label>
              <label class="form-field full"
                ><text>备注</text
                ><textarea
                  v-model="assessForm.remark"
                  maxlength="255"
                  placeholder="考核说明、主要问题或改善建议"
                ></textarea>
              </label>
            </view>
          </template>

          <template v-else-if="dialogMode === 'improve-create'">
            <view class="form-grid">
              <label class="form-field"
                ><text>供应商 *</text
                ><select v-if="suppliers.length" v-model="improveForm.supplier_id">
                  <option value="">请选择供应商</option>
                  <option v-for="item in suppliers" :key="item.id" :value="item.id">
                    {{ item.supplier_code }} · {{ item.supplier_name }}
                  </option></select
                ><input v-else v-model="improveForm.supplier_id" type="number" placeholder="供应商 ID"
              /></label>
              <label class="form-field"
                ><text>整改来源 *</text
                ><select v-model="improveForm.source_type">
                  <option v-for="item in sourceOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
                </select></label
              >
              <label class="form-field"
                ><text>来源记录 ID</text><input v-model="improveForm.source_id" type="number" placeholder="可选"
              /></label>
              <label class="form-field"
                ><text>截止日期</text><input v-model="improveForm.deadline" type="date"
              /></label>
              <label class="form-field full"
                ><text>问题描述 *</text
                ><textarea
                  v-model="improveForm.problem"
                  maxlength="500"
                  placeholder="说明来料、客诉或考核低评级问题"
                ></textarea>
              </label>
              <label class="form-field full"
                ><text>整改要求 *</text
                ><textarea
                  v-model="improveForm.require_desc"
                  maxlength="500"
                  placeholder="明确根因分析、措施、期限与验证要求"
                ></textarea>
              </label>
            </view>
          </template>

          <template v-else-if="dialogMode === 'reply'">
            <view class="context-card"
              ><view class="strong">{{ current?.problem }}</view
              ><view class="sub">{{ current?.require_desc }}</view></view
            >
            <view class="form-grid"
              ><label class="form-field full"
                ><text>供应商回复 *</text
                ><textarea
                  v-model="actionForm.reply_content"
                  class="reply-textarea"
                  placeholder="填写根因、纠正措施、完成日期及证据说明"
                ></textarea></label
            ></view>
          </template>

          <template v-else>
            <view class="context-card"
              ><view class="strong">{{ current?.problem }}</view
              ><view class="reply-history"
                ><text class="sub">供应商回复：</text>{{ current?.reply_content || '-' }}</view
              ></view
            >
            <view class="form-grid"
              ><label class="form-field full"
                ><text>验证结果 *</text
                ><select v-model="actionForm.verify_result">
                  <option value="1">有效，关闭整改</option>
                  <option value="2">无效，退回供应商重新回复</option>
                </select></label
              ></view
            >
          </template>

          </view><view class="modal-actions"
            ><button class="secondary" @click="dialogOpen = false">取消</button
            ><button class="primary" :disabled="dialogSaving" @click="submitDialog">
              {{ dialogSaving ? '提交中...' : dialogMode === 'verify' ? '确认验证' : '保存' }}
            </button></view
          >
        </view></view
      >
    </view>
  </AppShell>
</template>

<style scoped>
.module-head {
  display: flex;
  justify-content: space-between;
  gap: 24px;
  align-items: center;
  margin-bottom: 16px;
  padding: 24px;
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
  gap: 10px;
}
.head-stat {
  min-width: 92px;
  padding: 11px 13px;
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.1);
  text-align: right;
}
.stat-number {
  display: block;
  font-size: 25px;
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
  padding: 9px 18px;
  border-radius: 8px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  cursor: pointer;
}
.tab.active {
  color: #fff;
  background: var(--qms-primary);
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
  grid-template-columns: 2fr repeat(3, 1fr);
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
  min-height: 90px;
  resize: vertical;
}
.form-field input:disabled {
  background: var(--qms-surface-muted);
  color: var(--qms-text-muted);
}
.toolbar-actions {
  display: flex;
  gap: 8px;
}
.table-panel {
  padding: 16px;
}
.table-heading {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 12px;
}
.section-title {
  font-size: 17px;
  font-weight: 700;
  color: var(--qms-heading);
}
.section-sub {
  color: var(--qms-text-muted);
  font-size: 12px;
  margin-top: 4px;
}
.record-count {
  color: var(--qms-text-secondary);
  font-size: 12px;
}
.table-wrap {
  overflow-x: auto;
}
.data-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.assess-table {
  min-width: 1280px;
}
.improve-table {
  min-width: 1420px;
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
.remark-text,
.require-text {
  max-width: 220px;
}
.score-block {
  display: flex;
  align-items: center;
  gap: 7px;
}
.total-score {
  font-size: 18px;
  font-weight: 800;
  color: var(--qms-heading);
}
.grade-badge {
  width: 24px;
  height: 24px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 6px;
  font-weight: 800;
}
.grade-a {
  background: var(--qms-success-soft);
  color: var(--qms-success);
}
.grade-b {
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
}
.grade-c {
  background: var(--qms-warning-soft);
  color: var(--qms-warning);
}
.grade-d {
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
}
.problem-cell {
  max-width: 280px;
}
.reply-cell {
  max-width: 250px;
  color: var(--qms-text-secondary);
  line-height: 1.55;
}
.badge {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 12px;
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
.badge.warn {
  background: var(--qms-warning-soft);
  color: var(--qms-warning);
}
.badge.muted-badge {
  background: var(--qms-surface-muted);
  color: var(--qms-text-secondary);
}
.actions {
  min-width: 105px;
}
.actions button + button {
  margin-top: 6px;
}
.empty {
  text-align: center;
  padding: 38px !important;
  color: var(--qms-text-muted);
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
.error,
.dialog-error {
  padding: 11px 13px;
  margin-bottom: 12px;
  border-radius: 8px;
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
}
.dialog-error {
  margin-bottom: 14px;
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
  width: min(820px, 96vw);
  max-height: 92vh;
  overflow-y: auto;
  padding: 22px;
  border-radius: 14px;
  background: var(--qms-surface);
  box-shadow: 0 24px 80px rgba(8, 20, 35, 0.28);
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  color: var(--qms-heading);
  margin-bottom: 14px;
}
.flow-note {
  padding: 10px 12px;
  margin-bottom: 14px;
  border-radius: 8px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  font-size: 12px;
}
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
.full {
  grid-column: 1 / -1;
}
.context-card {
  padding: 14px;
  margin-bottom: 14px;
  border-radius: 9px;
  background: var(--qms-surface-muted);
  color: var(--qms-text);
}
.reply-history {
  margin-top: 10px;
  line-height: 1.6;
}
.reply-textarea {
  min-height: 150px !important;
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
button.primary,
button.create-button {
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
  .full {
    grid-column: auto;
  }
  .tabs {
    overflow-x: auto;
  }
  .toolbar-actions {
    flex-wrap: wrap;
  }
}
.supplier-workspace .assess-table { min-width: 1080px; }
.supplier-workspace .improve-table { min-width: 1160px; }
.supplier-workspace .score-block { font-variant-numeric: tabular-nums; }
.supplier-workspace .form-grid > label { min-width: 0; }
.supplier-workspace .record-count { white-space: nowrap; }
</style>
