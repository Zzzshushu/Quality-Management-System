<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { ncrApi } from '../../api/ncr';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const rows = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const loading = ref(false);
const error = ref('');
const filters = reactive({ keyword: '', source_type: '', status: '', disposition: '', date_from: '', date_to: '' });

const dialogOpen = ref(false);
const dialogMode = ref('mrb');
const dialogSaving = ref(false);
const dialogError = ref('');
const current = ref(null);
const form = reactive(emptyForm());

const dispositionOptions = [
  { value: 1, label: '退货' },
  { value: 2, label: '让步接收' },
  { value: 3, label: '返工' },
  { value: 4, label: '挑选' },
  { value: 5, label: '报废' }
];

const pages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
const pendingCount = computed(() => rows.value.filter((row) => Number(row.status) === 1).length);
const reviewingCount = computed(() => rows.value.filter((row) => Number(row.status) === 2).length);
const disposedCount = computed(() => rows.value.filter((row) => Number(row.status) === 3).length);
const dialogTitle = computed(() => {
  if (dialogMode.value === 'mrb') return `MRB 评审 · ${current.value?.ncr_no || ''}`;
  if (dialogMode.value === 'close') return `关闭 NCR · ${current.value?.ncr_no || ''}`;
  return `处置执行 · ${current.value?.ncr_no || ''}`;
});

function emptyForm() {
  return { disposition: '', mrb_result: '', owner_id: '', remark: '', close: false };
}

function statusText(status) {
  return { 1: '待处理', 2: 'MRB 评审中', 3: '已处置', 4: '已关闭' }[Number(status)] || '-';
}

function statusClass(status) {
  return { 1: 'wait', 2: 'review', 3: 'done', 4: 'closed' }[Number(status)] || '';
}

function sourceText(value) {
  return (
    { IQC: 'IQC 来料', IPQC: 'IPQC 制程', FQC: 'FQC 成品', OQC: 'OQC 出货', CUSTOMER: '客诉', OTHER: '其他' }[value] ||
    value ||
    '-'
  );
}

function defectSummary(row) {
  const defects = row.defects || [];
  if (!defects.length) return row.defect_desc || '-';
  return defects
    .slice(0, 2)
    .map((item) => item.defect_name || item.defect_desc || '不良记录')
    .join('；');
}

function capaStatus(value) {
  return { 1: '进行中', 2: '待验证', 3: '已关闭' }[Number(value)] || '-';
}

function capaVerification(value) {
  return { 1: '验证有效', 2: '验证无效', 3: '待验证' }[Number(value)] || '未验证';
}

function actionText(row) {
  if (row.next_action === 'MRB_REVIEW') return '待 MRB 评审';
  if (row.next_action === 'DISPOSE') return '待执行处置';
  if (row.next_action === 'CLOSE') return '待关闭';
  return '流程已完成';
}

async function loadList() {
  loading.value = true;
  error.value = '';
  try {
    const result = await ncrApi.list({ page: page.value, page_size: pageSize.value, ...filters });
    rows.value = result.list || [];
    total.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  } finally {
    loading.value = false;
  }
}

function search() {
  page.value = 1;
  loadList();
}

function resetFilters() {
  Object.assign(filters, { keyword: '', source_type: '', status: '', disposition: '', date_from: '', date_to: '' });
  search();
}

function goPage(target) {
  if (target < 1 || target > pages.value || target === page.value) return;
  page.value = target;
  loadList();
}

function resetDialog(row, mode) {
  current.value = row;
  dialogMode.value = mode;
  dialogError.value = '';
  Object.assign(form, {
    disposition: row.disposition || '',
    mrb_result: row.mrb_result || '',
    owner_id: row.owner_id || auth.user?.id || '',
    remark: row.remark || '',
    close: mode === 'close'
  });
  dialogOpen.value = true;
}

function openMrb(row) {
  resetDialog(row, 'mrb');
}

function openDispose(row) {
  resetDialog(row, Number(row.status) === 3 ? 'close' : 'dispose');
}

async function submitDialog() {
  dialogError.value = '';
  if (!current.value?.id) return;
  if (!form.mrb_result.trim() && dialogMode.value !== 'close') {
    dialogError.value = '请填写 MRB 评审结论';
    return;
  }
  if (!form.disposition && dialogMode.value !== 'close') {
    dialogError.value = '请选择 MRB 处置方式';
    return;
  }
  dialogSaving.value = true;
  try {
    if (dialogMode.value === 'mrb') {
      await ncrApi.submitMrb({
        id: current.value.id,
        disposition: Number(form.disposition),
        mrb_result: form.mrb_result,
        owner_id: form.owner_id ? Number(form.owner_id) : undefined,
        remark: form.remark
      });
      uni.showToast({ title: 'MRB 评审已提交', icon: 'success' });
    } else {
      const payload = { id: current.value.id, close: dialogMode.value === 'close' ? true : form.close };
      if (dialogMode.value !== 'close') {
        payload.disposition = Number(form.disposition);
        payload.mrb_result = form.mrb_result;
        payload.owner_id = form.owner_id ? Number(form.owner_id) : undefined;
        payload.remark = form.remark;
      }
      await ncrApi.dispose(payload);
      uni.showToast({ title: payload.close ? 'NCR 已关闭' : '处置已执行', icon: 'success' });
    }
    dialogOpen.value = false;
    await loadList();
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

onMounted(loadList);
</script>

<template>
  <AppShell class="ncr-workspace quality-detail">
    <view class="module-head">
      <view>
        <view class="eyebrow">NONCONFORMANCE · MRB</view>
        <view class="module-title">不合格与 MRB 处置</view>
        <view class="module-sub">按待处理、评审、处置、关闭四态闭环追踪质量异常。</view>
      </view>
      <view class="head-stats">
        <view class="head-stat"
          ><text class="stat-number">{{ pendingCount }}</text
          ><text class="stat-label">本页待处理</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ reviewingCount }}</text
          ><text class="stat-label">MRB 评审中</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ disposedCount }}</text
          ><text class="stat-label">待关闭</text></view
        >
      </view>
    </view>

    <view class="panel filter-panel">
      <view class="filter-grid">
        <label class="field wide-field"
          ><text>关键字</text
          ><input v-model="filters.keyword" placeholder="NCR号、检验单号、工单号、不良描述" @confirm="search"
        /></label>
        <label class="field"
          ><text>来源</text>
          <select v-model="filters.source_type">
            <option value="">全部来源</option>
            <option value="IQC">IQC 来料</option>
            <option value="IPQC">IPQC 制程</option>
            <option value="FQC">FQC 成品</option>
            <option value="OQC">OQC 出货</option>
            <option value="CUSTOMER">客诉</option>
            <option value="OTHER">其他</option>
          </select>
        </label>
        <label class="field"
          ><text>状态</text>
          <select v-model="filters.status">
            <option value="">全部状态</option>
            <option value="1">待处理</option>
            <option value="2">MRB 评审中</option>
            <option value="3">已处置</option>
            <option value="4">已关闭</option>
          </select>
        </label>
        <label class="field"
          ><text>处置方式</text>
          <select v-model="filters.disposition">
            <option value="">全部处置</option>
            <option v-for="item in dispositionOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
          </select>
        </label>
        <label class="field"><text>创建日期起</text><input v-model="filters.date_from" type="date" /></label>
        <label class="field"><text>创建日期止</text><input v-model="filters.date_to" type="date" /></label>
      </view>
      <view class="filter-actions"
        ><button class="secondary" @click="resetFilters">重置</button
        ><button class="primary" :disabled="loading" @click="search">{{ loading ? '查询中' : '查询' }}</button></view
      >
    </view>

    <view v-if="error" class="error">{{ error }}</view>
    <view class="panel table-panel">
      <view class="section-head"
        ><view
          ><view class="section-title">NCR 清单</view><view class="section-sub">共 {{ total }} 条</view></view
        ></view
      >
      <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
        <table class="ncr-table">
          <thead>
            <tr>
              <th>NCR / 来源</th>
              <th>产品 / 批次</th>
              <th>不良信息</th>
              <th>数量</th>
              <th>状态</th>
              <th>MRB / 处置</th>
              <th>责任人</th>
              <th>关联 CAPA</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td>
                <view class="strong">{{ row.ncr_no }}</view><view class="sub"
                  >{{ sourceText(row.source_type) }} · {{ row.inspection_order_no || '-' }}</view
                ><view v-if="row.work_order_no" class="sub">工单 {{ row.work_order_no }}</view>
              </td>
              <td>
                <view>{{ row.product_name || '-' }}</view><view class="sub">{{ row.product_code || '-' }}</view
                ><view class="sub">批次 {{ row.lot_no || '-' }}</view>
              </td>
              <td class="desc-cell">
                <view>{{ defectSummary(row) }}</view><view v-if="row.defects?.length" class="sub"
                  >缺陷记录 {{ row.defects.length }} 条</view
                >
              </td>
              <td>
                {{ row.qty }}<view class="sub">{{ row.unit || '' }}</view>
              </td>
              <td>
                <span class="badge" :class="statusClass(row.status)">{{ statusText(row.status) }}</span><view
                  class="sub"
                  >{{ actionText(row) }}</view
                >
              </td>
              <td>
                <view>{{ row.disposition_name || '-' }}</view><view class="sub mrb-text">{{
                  row.mrb_result || '尚未形成评审结论'
                }}</view>
              </td>
              <td>
                {{ row.owner_name || '-' }}<view v-if="row.close_date" class="sub">关闭 {{ row.close_date }}</view>
              </td>
              <td>
                <view v-for="capa in row.capas" :key="capa.id" class="capa-item"
                  ><text class="strong">{{ capa.capa_no }}</text
                  ><view class="sub">{{ capaStatus(capa.status) }} · {{ capaVerification(capa.verify_result) }}</view
                  ><view v-if="capa.due_date" class="sub">到期 {{ capa.due_date }}</view></view
                >
                ><view v-if="!row.capas?.length" class="muted">未关联</view>
              </td>
              <td class="actions">
                <button
                  v-if="auth.hasPermission('ncr:mrb') && row.can_submit_mrb"
                  class="small primary"
                  @click="openMrb(row)"
                >
                  MRB 评审
                </button>
                <button
                  v-if="auth.hasPermission('ncr:dispose') && row.can_dispose"
                  class="small"
                  :class="Number(row.status) === 3 ? 'success' : 'primary'"
                  @click="openDispose(row)"
                >
                  {{ Number(row.status) === 3 ? '关闭 NCR' : '执行处置' }}
                </button>
                <text v-if="!row.can_submit_mrb && !row.can_dispose" class="muted">已闭环</text>
              </td>
            </tr>
            <tr v-if="!rows.length">
              <td colspan="9" class="empty">{{ loading ? '正在加载' : '暂无 NCR 数据' }}</td>
            </tr>
          </tbody>
        </table>
      </view>
      <view class="pager"
        ><text>第 {{ page }} / {{ pages }} 页</text
        ><view class="pager-actions"
          ><button class="secondary small" :disabled="page <= 1" @click="goPage(page - 1)">上一页</button
          ><button class="secondary small" :disabled="page >= pages" @click="goPage(page + 1)">下一页</button></view
        ></view
      >
    </view>

    <view v-if="dialogOpen" class="modal-mask" @click.self="dialogOpen = false">
      <view class="modal-card workspace-dialog">
        <view class="modal-title">{{ dialogTitle }}</view><view class="workspace-dialog-body">
        <view class="flow-note"
          ><text>来源：{{ sourceText(current?.source_type) }}</text
          ><text>关联单：{{ current?.inspection_order_no || '-' }}</text
          ><text>当前状态：{{ statusText(current?.status) }}</text></view
        >
        <view class="form-grid">
          <label class="form-field"
            ><text>处置方式</text>
            <select v-model="form.disposition" :disabled="dialogMode === 'close'">
              <option value="">请选择</option>
              <option v-for="item in dispositionOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
          </label>
          <label class="form-field"
            ><text>处置责任人 ID</text
            ><input
              v-model="form.owner_id"
              type="number"
              :disabled="dialogMode === 'close'"
              placeholder="默认当前用户"
            /><small>责任人：{{ current?.owner_name || auth.displayName }}</small></label
          >
          <label class="form-field full"
            ><text>MRB 评审结论</text
            ><textarea
              v-model="form.mrb_result"
              :disabled="dialogMode === 'close'"
              maxlength="255"
              placeholder="填写评审依据、结论和放行/隔离要求"
            />
          </label>
          <label class="form-field full"
            ><text>备注</text
            ><textarea v-model="form.remark" :disabled="dialogMode === 'close'" maxlength="255" placeholder="可选" />
          </label>
          <label v-if="dialogMode === 'dispose'" class="check-field"
            ><switch :checked="form.close" @change="form.close = $event.detail.value" /><text
              >处置完成后立即关闭 NCR</text
            ></label
          >
        </view>
        <view v-if="dialogError" class="error">{{ dialogError }}</view>
        </view><view class="modal-actions"
          ><button class="secondary" @click="dialogOpen = false">取消</button
          ><button class="primary" :disabled="dialogSaving" @click="submitDialog">
            {{
              dialogSaving
                ? '提交中'
                : dialogMode === 'mrb'
                  ? '提交 MRB'
                  : dialogMode === 'close'
                    ? '确认关闭'
                    : '执行处置'
            }}
          </button></view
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
  background: radial-gradient(circle at 78% 15%, #b9672d 0, transparent 30%), linear-gradient(120deg, #19252f, #4f3528);
}
.eyebrow {
  color: #efc5a3;
  font-size: 11px;
  letter-spacing: 1.6px;
}
.module-title {
  margin: 8px 0;
  font-size: 25px;
  font-weight: 750;
}
.module-sub {
  color: #e5d7ce;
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
  color: #eadbd1;
  font-size: 11px;
}
.panel {
  background: #fff;
  border: 1px solid #e9edf4;
  border-radius: 12px;
}
.filter-panel {
  display: flex;
  gap: 16px;
  align-items: flex-end;
  padding: 16px;
  margin-bottom: 14px;
}
.filter-grid {
  flex: 1;
  display: grid;
  grid-template-columns: 2fr repeat(3, 1fr) repeat(2, 1fr);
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
.filter-actions {
  display: flex;
  gap: 8px;
}
.table-panel {
  padding: 16px;
}
.section-head {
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
.table-wrap {
  overflow-x: auto;
}
.ncr-table {
  width: 100%;
  min-width: 1480px;
  border-collapse: collapse;
  font-size: 13px;
}
.ncr-table th {
  padding: 10px;
  text-align: left;
  background: #f7f9fc;
  color: #64748b;
  font-weight: 600;
  white-space: nowrap;
}
.ncr-table td {
  padding: 12px 10px;
  border-top: 1px solid #edf0f5;
  vertical-align: top;
  color: #344256;
}
.desc-cell {
  max-width: 240px;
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
.mrb-text {
  max-width: 220px;
  white-space: normal;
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
  color: #1769e0;
}
.badge.done {
  background: #fff1e7;
  color: #b45c15;
}
.badge.closed {
  background: #e8f8ef;
  color: #16864b;
}
.capa-item + .capa-item {
  margin-top: 8px;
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
  width: min(760px, 96vw);
  max-height: 90vh;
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
  display: flex;
  flex-wrap: wrap;
  gap: 8px 18px;
  padding: 10px 12px;
  margin-bottom: 16px;
  border-radius: 8px;
  background: #fff7ef;
  color: #75533d;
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
.form-field small {
  color: #8893a4;
}
.form-field textarea {
  min-height: 82px;
  resize: vertical;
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
  background: #b45c15;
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
  .filter-panel {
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
}
.ncr-workspace .ncr-table { min-width: 1120px; }
.ncr-workspace .ncr-table td { overflow-wrap: anywhere; }
.ncr-workspace .ncr-table td:last-child { min-width: 132px; }
.ncr-workspace .section-head { padding-bottom: 10px; border-bottom: 1px solid var(--qms-border); }
</style>
