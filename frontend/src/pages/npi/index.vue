<script setup>
import { computed, reactive, ref } from 'vue';
import { onLoad } from '@dcloudio/uni-app';
import AppShell from '../../components/AppShell.vue';
import { npiApi } from '../../api/m11';
import { baseDataApi } from '../../api/base';
import { standardApi } from '../../api/std';
import { userApi } from '../../api/system';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const loading = ref(false);
const error = ref('');
const rows = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const savingId = ref(null);
const filters = reactive({ id: '', keyword: '', stage: '', status: '' });

const dialogOpen = ref(false);
const dialogMode = ref('create');
const dialogSaving = ref(false);
const dialogError = ref('');
const current = ref(null);
const form = reactive(emptyForm());

const products = ref([]);
const customers = ref([]);
const owners = ref([]);
const sips = ref([]);

const stages = [
  { value: 'EV', label: '工程验证', short: 'EV' },
  { value: 'DV', label: '设计验证', short: 'DV' },
  { value: 'PV', label: '生产验证', short: 'PV' },
  { value: 'MP', label: '量产', short: 'MP' }
];

const missingLabels = {
  MP_STAGE: '进入 MP 阶段',
  SAMPLE_EVAL: '样品评估',
  RISK_DESC: '风险识别',
  TRIAL_STATUS: '试产跟进',
  EFFECTIVE_SIP: '生效 SIP'
};

const pages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
const inProgressCount = computed(() => rows.value.filter((row) => Number(row.status) === 1).length);
const mpReadyCount = computed(() => rows.value.filter((row) => Number(row.status) === 1 && row.stage === 'MP').length);
const completedCount = computed(() => rows.value.filter((row) => Number(row.status) === 2).length);
const canSave = computed(() => auth.hasPermission('npi:save'));
const dialogTitle = computed(() => {
  if (dialogMode.value === 'create') return '新建 NPI 项目';
  if (dialogMode.value === 'complete') return `完成 NPI · ${current.value?.npi_no || ''}`;
  return `编辑 NPI · ${current.value?.npi_no || ''}`;
});
const formStageOptions = computed(() => {
  if (dialogMode.value === 'create') return stages.slice(0, 1);
  const index = stages.findIndex((item) => item.value === (current.value?.stage || form.stage));
  return index < 0 ? stages.slice(0, 1) : stages.slice(index, index + 2);
});

function emptyForm() {
  return {
    id: null,
    npi_no: '',
    project_name: '',
    product_id: '',
    customer_id: '',
    stage: 'EV',
    owner_id: auth.user?.id || '',
    sample_eval: '',
    risk_desc: '',
    trial_status: '',
    sip_id: '',
    status: 1,
    complete: false
  };
}

function statusClass(status) {
  return Number(status) === 2 ? 'closed' : 'active';
}

function sipStatusText(status) {
  return Number(status) === 2 ? '生效' : Number(status) === 1 ? '草稿' : '停用';
}

function stageIndex(value) {
  return stages.findIndex((item) => item.value === value);
}

function stageClass(row, index) {
  const rowIndex = stageIndex(row.stage);
  if (Number(row.status) === 2) return index <= rowIndex ? 'done' : 'pending';
  if (index < rowIndex) return 'done';
  if (index === rowIndex) return 'current';
  return 'pending';
}

function completionChecklist(row) {
  const missing = Array.isArray(row.completion_missing) ? row.completion_missing : [];
  return [
    { label: '样品', done: !missing.includes('SAMPLE_EVAL') },
    { label: '风险', done: !missing.includes('RISK_DESC') },
    { label: '试产', done: !missing.includes('TRIAL_STATUS') },
    { label: 'SIP', done: !missing.includes('EFFECTIVE_SIP') }
  ];
}

function missingText(row) {
  const missing = Array.isArray(row.completion_missing) ? row.completion_missing : [];
  if (!missing.length) return Number(row.status) === 2 ? '项目已闭环' : '满足完成条件';
  return missing.map((item) => missingLabels[item] || item).join('、');
}

async function loadList() {
  loading.value = true;
  error.value = '';
  try {
    const result = await npiApi.list({ page: page.value, page_size: pageSize.value, ...filters });
    rows.value = result.list || [];
    total.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  } finally {
    loading.value = false;
  }
}

async function loadOptions() {
  const tasks = [];
  if (auth.hasPermission('base:product:list')) {
    tasks.push(
      baseDataApi.list('product', { page: 1, page_size: 200, status: 1 }).then((result) => {
        products.value = result.list || [];
      })
    );
  }
  if (auth.hasPermission('base:customer:list')) {
    tasks.push(
      baseDataApi.list('customer', { page: 1, page_size: 200, status: 1 }).then((result) => {
        customers.value = result.list || [];
      })
    );
  }
  if (auth.hasPermission('system:user:list')) {
    tasks.push(
      userApi.list({ page: 1, page_size: 200, status: 1 }).then((result) => {
        owners.value = result.list || [];
      })
    );
  }
  if (auth.hasPermission('std:sip:list')) {
    tasks.push(
      standardApi.standards({ page: 1, page_size: 200 }).then((result) => {
        sips.value = result.list || [];
      })
    );
  }
  await Promise.allSettled(tasks);
}

function search() {
  page.value = 1;
  loadList();
}

function resetFilters() {
  Object.assign(filters, { id: '', keyword: '', stage: '', status: '' });
  search();
}

function goPage(target) {
  if (target < 1 || target > pages.value || target === page.value) return;
  page.value = target;
  loadList();
}

function fillForm(row) {
  Object.assign(form, {
    id: row?.id || null,
    npi_no: row?.npi_no || '',
    project_name: row?.project_name || '',
    product_id: row?.product_id || '',
    customer_id: row?.customer_id || '',
    stage: row?.stage || 'EV',
    owner_id: row?.owner_id || auth.user?.id || '',
    sample_eval: row?.sample_eval || '',
    risk_desc: row?.risk_desc || '',
    trial_status: row?.trial_status || '',
    sip_id: row?.sip_id || '',
    status: row?.status || 1,
    complete: false
  });
}

function openDialog(mode, row = null) {
  current.value = row;
  dialogMode.value = mode;
  dialogError.value = '';
  fillForm(row);
  if (mode === 'complete') form.complete = true;
  dialogOpen.value = true;
}

function createProject() {
  openDialog('create');
}

function editProject(row) {
  openDialog('edit', row);
}

function completeProject(row) {
  openDialog('complete', row);
}

function nullableId(value) {
  const id = Number(value);
  return id > 0 ? id : undefined;
}

function rowPayload(row, changes = {}) {
  return {
    id: row.id,
    npi_no: row.npi_no,
    project_name: row.project_name,
    product_id: nullableId(row.product_id),
    customer_id: nullableId(row.customer_id),
    stage: row.stage,
    owner_id: nullableId(row.owner_id),
    sample_eval: row.sample_eval || '',
    risk_desc: row.risk_desc || '',
    trial_status: row.trial_status || '',
    sip_id: nullableId(row.sip_id),
    status: Number(row.status),
    ...changes
  };
}

function advanceProject(row) {
  if (!row.can_advance || !row.next_stage || savingId.value) return;
  uni.showModal({
    title: '推进 NPI 阶段',
    content: `确认将 ${row.npi_no} 从 ${row.stage} 推进到 ${row.next_stage}？`,
    success: async (result) => {
      if (!result.confirm) return;
      savingId.value = row.id;
      try {
        await npiApi.save(rowPayload(row, { stage: row.next_stage }));
        uni.showToast({ title: `已推进至 ${row.next_stage}`, icon: 'success' });
        await loadList();
      } catch (e) {
        uni.showToast({ title: e.message, icon: 'none' });
      } finally {
        savingId.value = null;
      }
    }
  });
}

async function submitDialog() {
  dialogError.value = '';
  if (!form.project_name.trim()) {
    dialogError.value = '请填写项目名称';
    return;
  }
  dialogSaving.value = true;
  try {
    await npiApi.save({
      id: form.id || undefined,
      npi_no: form.npi_no.trim() || undefined,
      project_name: form.project_name.trim(),
      product_id: nullableId(form.product_id),
      customer_id: nullableId(form.customer_id),
      stage: form.stage,
      owner_id: nullableId(form.owner_id),
      sample_eval: form.sample_eval,
      risk_desc: form.risk_desc,
      trial_status: form.trial_status,
      sip_id: nullableId(form.sip_id),
      status: form.complete ? 2 : 1
    });
    dialogOpen.value = false;
    uni.showToast({ title: form.complete ? 'NPI 已完成' : '保存成功', icon: 'success' });
    await loadList();
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

onLoad(async (options) => {
  if (/^[1-9]\d*$/.test(options?.id || '')) filters.id = options.id;
  await Promise.all([loadList(), loadOptions()]);
});
</script>

<template>
  <AppShell class="npi-workspace quality-detail">
    <view class="npi-page">
      <view class="module-head">
        <view class="head-copy">
          <view class="eyebrow">NEW PRODUCT INTRODUCTION</view>
          <view class="module-title">NPI 新产品导入</view>
          <view class="module-sub">样品评估、阶段推进、试产风险与 SIP 准入统一跟踪</view>
        </view>
        <view class="head-stats">
          <view class="head-stat"
            ><text class="stat-number">{{ inProgressCount }}</text
            ><text class="stat-label">本页进行中</text></view
          >
          <view class="head-stat"
            ><text class="stat-number">{{ mpReadyCount }}</text
            ><text class="stat-label">MP 待准入</text></view
          >
          <view class="head-stat"
            ><text class="stat-number">{{ completedCount }}</text
            ><text class="stat-label">本页已完成</text></view
          >
        </view>
      </view>

      <view class="stage-flow panel">
        <view v-for="(stage, index) in stages" :key="stage.value" class="stage-flow-item">
          <view class="stage-dot">{{ stage.short }}</view>
          <view class="stage-label">{{ stage.label }}</view>
          <view v-if="index < stages.length - 1" class="stage-line"></view>
        </view>
      </view>

      <view v-if="error" class="error">{{ error }}</view>

      <view class="toolbar-panel panel">
        <view class="filter-grid">
          <label class="field"
            ><text>关键字</text
            ><input v-model="filters.keyword" placeholder="编号、项目、样品评估或风险" @keyup.enter="search"
          /></label>
          <label class="field"
            ><text>阶段</text
            ><select v-model="filters.stage">
              <option value="">全部阶段</option>
              <option v-for="stage in stages" :key="stage.value" :value="stage.value">
                {{ stage.label }} {{ stage.short }}
              </option>
            </select></label
          >
          <label class="field"
            ><text>状态</text
            ><select v-model="filters.status">
              <option value="">全部状态</option>
              <option value="1">进行中</option>
              <option value="2">已完成</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions">
          <button class="secondary" @click="resetFilters">{{ filters.id ? '查看全部项目' : '重置' }}</button>
          <button class="primary" @click="search">查询</button>
          <button v-if="canSave" class="create-button" @click="createProject">新建 NPI</button>
        </view>
      </view>

      <view class="table-panel panel">
        <view class="table-heading">
          <view>
            <view class="section-title">项目台账</view>
            <view class="section-sub">阶段只能逐级推进，完成后自动锁定</view>
          </view>
          <view class="record-count">共 {{ total }} 个项目</view>
        </view>
        <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
          <table class="data-table npi-table">
            <thead>
              <tr>
                <th>NPI 项目</th>
                <th>产品 / 客户</th>
                <th>阶段进度</th>
                <th>完成准入</th>
                <th>SIP</th>
                <th>负责人</th>
                <th>状态</th>
                <th class="workspace-row-operations">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.id">
                <td>
                  <view class="strong">{{ row.npi_no }}</view><view class="sub">{{ row.project_name }}</view>
                </td>
                <td>
                  <view>{{ row.product_name || '未关联产品' }}</view><view class="sub">{{
                    row.customer_name || '未关联客户'
                  }}</view>
                </td>
                <td>
                  <view class="mini-stage-track"
                    ><view
                      v-for="(stage, index) in stages"
                      :key="stage.value"
                      class="mini-stage"
                      :class="stageClass(row, index)"
                      >{{ stage.short }}</view
                    ></view
                  >
                  <view class="sub">{{ row.stage_name }} · {{ row.stage_progress }}%</view>
                </td>
                <td class="completion-cell">
                  <view class="check-list"
                    ><view
                      v-for="item in completionChecklist(row)"
                      :key="item.label"
                      class="check-item"
                      :class="{ done: item.done }"
                      >{{ item.done ? '✓' : '○' }} {{ item.label }}</view
                    ></view
                  >
                  <view class="sub missing-text">{{ missingText(row) }}</view>
                </td>
                <td>
                  <view v-if="row.sip_no">{{ row.sip_no }} · {{ row.sip_version }}</view
                  ><view v-else class="muted">未关联</view
                  ><view v-if="row.sip_no" class="sub" :class="{ 'success-text': Number(row.sip_status) === 2 }"
                    >SIP {{ sipStatusText(row.sip_status) }}</view
                  >
                </td>
                <td>{{ row.owner_name || '-' }}</td>
                <td>
                  <text class="badge" :class="statusClass(row.status)">{{ row.status_name }}</text>
                </td>
                <td class="actions">
                  <template v-if="canSave && row.can_edit">
                    <button class="small secondary" @click="editProject(row)">编辑</button>
                    <button
                      v-if="row.can_advance"
                      class="small advance"
                      :disabled="savingId === row.id"
                      @click="advanceProject(row)"
                    >
                      推进至 {{ row.next_stage }}
                    </button>
                    <button v-if="row.can_complete" class="small success" @click="completeProject(row)">
                      完成项目
                    </button>
                  </template>
                  <view v-else-if="Number(row.status) === 2" class="muted">已归档</view>
                  <view v-else class="muted">仅查看</view>
                </td>
              </tr>
              <tr v-if="!loading && !rows.length">
                <td colspan="8" class="empty">暂无 NPI 项目</td>
              </tr>
              <tr v-if="loading">
                <td colspan="8" class="empty">正在加载...</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager">
          <text>第 {{ page }} / {{ pages }} 页</text>
          <view class="pager-actions"
            ><button class="secondary small" :disabled="page <= 1" @click="goPage(page - 1)">上一页</button
            ><button class="secondary small" :disabled="page >= pages" @click="goPage(page + 1)">下一页</button></view
          >
        </view>
      </view>

      <view v-if="dialogOpen" class="modal-mask" @click.self="dialogOpen = false">
        <view class="modal-card workspace-dialog">
          <view class="modal-title">{{ dialogTitle }}</view><view class="workspace-dialog-body">
          <view class="flow-note"
            >NPI 阶段严格按 EV → DV → PV → MP 推进。编辑时只能保持当前阶段或推进一级，完成项目后不可修改。</view
          >
          <view v-if="dialogError" class="dialog-error">{{ dialogError }}</view>
          <view class="form-grid">
            <label class="form-field"
              ><text>NPI 编号</text><input v-model="form.npi_no" placeholder="留空按编码规则自动生成"
            /></label>
            <label class="form-field"
              ><text>项目名称 *</text><input v-model="form.project_name" maxlength="128" placeholder="请输入项目名称"
            /></label>
            <label class="form-field"
              ><text>产品</text
              ><select v-if="products.length" v-model="form.product_id">
                <option value="">未关联</option>
                <option v-for="item in products" :key="item.id" :value="item.id">
                  {{ item.product_code }} · {{ item.product_name }}
                </option></select
              ><input v-else v-model="form.product_id" type="number" placeholder="产品 ID（可选）"
            /></label>
            <label class="form-field"
              ><text>客户</text
              ><select v-if="customers.length" v-model="form.customer_id">
                <option value="">未关联</option>
                <option v-for="item in customers" :key="item.id" :value="item.id">
                  {{ item.customer_code }} · {{ item.customer_name }}
                </option></select
              ><input v-else v-model="form.customer_id" type="number" placeholder="客户 ID（可选）"
            /></label>
            <label class="form-field"
              ><text>NPI 阶段</text
              ><select v-model="form.stage">
                <option v-for="stage in formStageOptions" :key="stage.value" :value="stage.value">
                  {{ stage.label }} {{ stage.short }}
                </option></select
              ><small v-if="dialogMode === 'edit'">仅可选择当前阶段或下一阶段</small></label
            >
            <label class="form-field"
              ><text>负责人</text
              ><select v-if="owners.length" v-model="form.owner_id">
                <option value="">未指定</option>
                <option v-for="item in owners" :key="item.id" :value="item.id">
                  {{ item.real_name || item.username }} · {{ item.username }}
                </option></select
              ><input v-else v-model="form.owner_id" type="number" placeholder="负责人用户 ID"
            /></label>
            <label class="form-field full"
              ><text>样品评估</text
              ><textarea
                v-model="form.sample_eval"
                maxlength="20000"
                placeholder="记录样品功能、尺寸、材料、可靠性等评估结论"
              ></textarea>
            </label>
            <label class="form-field full"
              ><text>风险识别</text
              ><textarea
                v-model="form.risk_desc"
                maxlength="20000"
                placeholder="记录设计、制程、供应、检验及量产风险与应对措施"
              ></textarea>
            </label>
            <label class="form-field"
              ><text>试产跟进状态</text
              ><input v-model="form.trial_status" maxlength="64" placeholder="如：试产中 / 已通过 / 待改善"
            /></label>
            <label class="form-field"
              ><text>关联生效 SIP</text
              ><select v-if="sips.length" v-model="form.sip_id">
                <option value="">未关联</option>
                <option v-for="item in sips" :key="item.id" :value="item.id">
                  {{ item.std_no }} · {{ item.std_name }}（{{ sipStatusText(item.status) }}）
                </option></select
              ><input v-else v-model="form.sip_id" type="number" placeholder="SIP ID（可选）"
            /></label>
          </view>
          <view v-if="form.complete" class="complete-warning"
            >完成校验：必须处于 MP、填写样品评估/风险识别/试产跟进，并关联生效 SIP。完成后项目将锁定。</view
          >
          </view><view class="modal-actions"
            ><button class="secondary" @click="dialogOpen = false">取消</button
            ><button class="primary" :disabled="dialogSaving" @click="submitDialog">
              {{ dialogSaving ? '保存中...' : form.complete ? '确认完成' : '保存' }}
            </button></view
          >
        </view>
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
  margin-bottom: 16px;
  padding: 24px;
  border-radius: 16px;
  color: #fff;
  background: radial-gradient(circle at 78% 12%, #4b70e2 0, transparent 32%), linear-gradient(120deg, #17243d, #243b67);
}
.eyebrow {
  color: #aebfe7;
  font-size: 11px;
  letter-spacing: 1.6px;
}
.module-title {
  margin: 8px 0;
  font-size: 25px;
  font-weight: 750;
}
.module-sub {
  color: #d5def1;
}
.head-stats {
  display: flex;
  gap: 12px;
}
.head-stat {
  min-width: 112px;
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
  color: #d8e1f4;
  font-size: 11px;
}
.panel {
  background: #fff;
  border: 1px solid #e9edf4;
  border-radius: 12px;
}
.stage-flow {
  display: flex;
  align-items: center;
  padding: 15px 24px;
  margin-bottom: 14px;
}
.stage-flow-item {
  position: relative;
  display: flex;
  align-items: center;
  gap: 8px;
  flex: 1;
}
.stage-dot {
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  color: #fff;
  background: #315acb;
  font-size: 11px;
  font-weight: 800;
  flex-shrink: 0;
}
.stage-label {
  color: #40506a;
  font-size: 12px;
  white-space: nowrap;
}
.stage-line {
  flex: 1;
  height: 1px;
  margin: 0 16px;
  background: #dfe5ef;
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
.form-field small {
  color: #8893a4;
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
.table-heading {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 12px;
}
.section-title {
  font-size: 17px;
  font-weight: 700;
  color: #1d2b44;
}
.section-sub {
  color: #7a8699;
  font-size: 12px;
  margin-top: 4px;
}
.record-count {
  color: #64748b;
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
.npi-table {
  min-width: 1420px;
}
.data-table th {
  padding: 10px;
  text-align: left;
  background: #f6f8fc;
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
.success-text {
  color: #16864b;
}
.mini-stage-track {
  display: flex;
  gap: 3px;
}
.mini-stage {
  padding: 3px 7px;
  border-radius: 5px;
  background: #eef1f6;
  color: #94a0b2;
  font-size: 10px;
  font-weight: 700;
}
.mini-stage.done {
  background: #e8f8ef;
  color: #16864b;
}
.mini-stage.current {
  background: #edf3ff;
  color: #315acb;
  box-shadow: inset 0 0 0 1px #b9ccf7;
}
.completion-cell {
  min-width: 210px;
}
.check-list {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}
.check-item {
  color: #8b96a7;
  font-size: 11px;
}
.check-item.done {
  color: #16864b;
}
.missing-text {
  max-width: 210px;
}
.badge {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 12px;
  white-space: nowrap;
}
.badge.active {
  background: #fff7e6;
  color: #b66a00;
}
.badge.closed {
  background: #e8f8ef;
  color: #16864b;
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
.flow-note {
  padding: 10px 12px;
  margin-bottom: 14px;
  border-radius: 8px;
  background: #f0f4ff;
  color: #49618f;
  font-size: 12px;
}
.dialog-error {
  padding: 10px 12px;
  margin-bottom: 14px;
  border-radius: 8px;
  background: #fff0f0;
  color: #c73535;
}
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
.full {
  grid-column: 1 / -1;
}
.complete-warning {
  margin-top: 14px;
  padding: 11px 13px;
  border-radius: 8px;
  background: #fff7e6;
  color: #9a5d00;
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
button.primary,
button.create-button {
  color: #fff;
  background: #315acb;
}
button.success,
button.advance {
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
  .stage-label {
    display: none;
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
  .stage-flow {
    overflow-x: auto;
  }
  .toolbar-actions {
    flex-wrap: wrap;
  }
}
.npi-workspace .npi-table { min-width: 1130px; }
.npi-workspace .stage-flow { flex-wrap: wrap; gap: 10px; }
.npi-workspace .mini-stage-track { flex-wrap: wrap; }
.npi-workspace .npi-table td:first-child { min-width: 150px; overflow-wrap: anywhere; }
</style>
