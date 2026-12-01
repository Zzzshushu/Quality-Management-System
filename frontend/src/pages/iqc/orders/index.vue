<script setup>
import { computed, reactive, ref } from 'vue';
import { onLoad } from '@dcloudio/uni-app';
import AppShell from '../../../components/AppShell.vue';
import { iqcApi } from '../../../api/iqc';
import { useAuthStore } from '../../../store/auth';

const ORDER_SAVE_PERM = 'iqc:order:save';
const ORDER_JUDGE_PERM = 'iqc:order:judge';
const auth = useAuthStore();
const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const error = ref('');
const saving = ref(false);
const pendingLots = ref([]);
const orderModal = ref(false);
const detailModal = ref(false);
const judgeModal = ref(false);
const currentDetail = ref(null);
const currentJudge = ref(null);
const judgeResults = ref([]);
const filters = reactive({ keyword: '', status: '', result: '' });
const orderForm = reactive(emptyOrder());
const judgeForm = reactive({ remark: '' });
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));

function emptyOrder() {
  return { id: null, lot_id: '', inspect_date: new Date().toISOString().slice(0, 10), remark: '' };
}

function orderStatusText(status) {
  return { 1: '待检', 2: '检验中', 3: '已完成', 4: '已关闭' }[Number(status)] || '-';
}

function resultText(result) {
  return { 1: '合格', 2: '不合格', 3: '让步' }[Number(result)] || '-';
}

function resultClass(result) {
  const value = Number(result);
  if (value === 1) return 'ok';
  if (value === 2) return 'bad';
  if (value === 3) return 'concession';
  return '';
}

function lotLabel(row) {
  return `${row.lot_no} / ${row.material_code} / ${row.supplier_name} / ${row.qty}`;
}

async function load() {
  error.value = '';
  try {
    const result = await iqcApi.orders({ page: page.value, page_size: pageSize.value, ...filters });
    list.value = result.list || [];
    total.value = result.total || 0;
  } catch (e) {
    error.value = e.message;
  }
}

function changePage(delta) {
  const target = page.value + delta;
  if (target < 1 || target > totalPages.value) return;
  page.value = target;
  return load();
}

function resetPageAndLoad() {
  page.value = 1;
  return load();
}

async function loadPendingLots() {
  const result = await iqcApi.lots({ page: 1, page_size: 100, lot_status: 1 });
  pendingLots.value = result.list || [];
}

function openCreate() {
  Object.assign(orderForm, emptyOrder());
  error.value = '';
  orderModal.value = true;
}

function openEdit(row) {
  Object.assign(orderForm, {
    id: row.id,
    lot_id: row.lot_id,
    inspect_date: row.inspect_date || new Date().toISOString().slice(0, 10),
    remark: row.remark || ''
  });
  error.value = '';
  orderModal.value = true;
}

async function saveOrder() {
  error.value = '';
  if (!orderForm.lot_id) {
    error.value = '请选择来料批次';
    return;
  }
  saving.value = true;
  try {
    const saved = await iqcApi.saveOrder({
      ...orderForm,
      id: orderForm.id || undefined,
      lot_id: Number(orderForm.lot_id)
    });
    orderModal.value = false;
    await Promise.all([load(), loadPendingLots()]);
    if (!orderForm.id) openJudge(saved);
    uni.showToast({ title: '开单成功', icon: 'success' });
  } catch (e) {
    error.value = e.message;
  } finally {
    saving.value = false;
  }
}

function openJudge(row) {
  currentJudge.value = row;
  judgeForm.remark = row.remark || '';
  judgeResults.value = (row.results || []).map((item) => ({
    standard_item_id: Number(item.standard_item_id),
    item_name: item.item_name,
    item_code: item.item_code,
    judge_type: Number(item.judge_type),
    lsl: item.lsl,
    usl: item.usl,
    target: item.target,
    sample_plan_code: item.sample_plan_code,
    ac: item.ac,
    re: item.re,
    measured_value: item.measured_value || '',
    qty_inspected: item.qty_inspected || '',
    qty_defect: item.qty_defect ?? '0',
    remark: item.remark || ''
  }));
  error.value = '';
  judgeModal.value = true;
}

async function submitJudge() {
  error.value = '';
  for (const row of judgeResults.value) {
    if (!row.qty_inspected || Number(row.qty_inspected) <= 0) {
      error.value = `${row.item_name || '检验项目'} 的检验数量必须大于 0`;
      return;
    }
    if (row.judge_type === 1 && row.measured_value === '') {
      error.value = `${row.item_name || '计量项目'} 必须录入实测值`;
      return;
    }
  }
  saving.value = true;
  try {
    const judged = await iqcApi.judge({
      order_id: currentJudge.value.id,
      results: judgeResults.value.map((row) => ({
        standard_item_id: row.standard_item_id,
        measured_value: row.measured_value,
        qty_inspected: String(row.qty_inspected),
        qty_defect: String(row.qty_defect || 0),
        remark: row.remark
      })),
      remark: judgeForm.remark
    });
    judgeModal.value = false;
    currentDetail.value = judged;
    detailModal.value = true;
    await load();
    uni.showToast({ title: judged.result === 1 ? '判定合格' : '判定不合格，已生成 NCR' });
  } catch (e) {
    error.value = e.message;
  } finally {
    saving.value = false;
  }
}

function viewDetail(row) {
  currentDetail.value = row;
  detailModal.value = true;
}

function transferNcr(row) {
  uni.showModal({
    title: '转 NCR',
    content: `确认将 ${row.order_no} 转为不合格单？`,
    success: async (result) => {
      if (!result.confirm) return;
      try {
        await iqcApi.createNcr({ order_id: row.id });
        await load();
        uni.showToast({ title: 'NCR 已生成', icon: 'success' });
      } catch (e) {
        error.value = e.message;
      }
    }
  });
}

onLoad((options) => {
  const status = String(options?.status ?? '');
  if (['1', '2', '3', '4'].includes(status)) filters.status = status;
});

async function initializePage() {
  try {
    await Promise.all([load(), auth.hasPermission('iqc:lot:list') ? loadPendingLots() : undefined]);
  } catch (e) {
    error.value = e.message;
  }
}
</script>
<template>
  <AppShell class="inspection-workspace iqc-orders" @ready="initializePage"
    ><view class="page-card"
      ><view class="toolbar"
        ><input
          v-model="filters.keyword"
          class="input"
          placeholder="IQC 检验单号"
          @confirm="resetPageAndLoad()"
        /><select
          v-model="filters.status"
          class="select"
          @change="
            page = 1;
            load();
          "
        >
          <option value="">全部状态</option>
          <option value="1">待检</option>
          <option value="2">检验中</option>
          <option value="3">已完成</option>
          <option value="4">已关闭</option></select
        ><select
          v-model="filters.result"
          class="select"
          @change="
            page = 1;
            load();
          "
        >
          <option value="">全部结论</option>
          <option value="1">合格</option>
          <option value="2">不合格</option>
          <option value="3">让步</option></select
        ><button class="secondary" @click="resetPageAndLoad()">查询</button
        ><button v-perm="ORDER_SAVE_PERM" class="primary" @click="openCreate">IQC 开单</button
        ><view class="muted summary">共 {{ total }} 单</view></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap inspection-list" tabindex="0" role="region" aria-label="检验列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>检验单号</th>
              <th>来料批次</th>
              <th>物料</th>
              <th>供应商</th>
              <th>送检/抽样</th>
              <th>检验员</th>
              <th>状态</th>
              <th>结论</th>
              <th>NCR</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td class="strong">
                <text class="order-code">{{ row.order_no }}</text><view class="sub">{{ row.inspect_date || '-' }}</view>
              </td>
              <td class="order-code">{{ row.lot_no }}</td>
              <td>
                {{ row.material_name || row.material_code }}
                <view v-if="row.material_name && row.material_code" class="sub order-code">{{ row.material_code }}</view>
              </td>
              <td>{{ row.supplier_name || '-' }}</td>
              <td class="order-quantity">{{ row.order_qty }} / {{ row.sample_qty }}</td>
              <td>{{ row.inspector_name || '-' }}</td>
              <td>
                <span class="inspection-status" :data-status="row.status">{{ orderStatusText(row.status) }}</span>
              </td>
              <td>
                <span class="result" :class="resultClass(row.result)">{{ resultText(row.result) }}</span>
              </td>
              <td class="order-code">{{ row.ncr_no || '-' }}</td>
              <td>
                <view class="actions"
                  ><button class="small secondary" @click="viewDetail(row)">详情</button
                  ><button
                    v-if="Number(row.status) === 1"
                    v-perm="ORDER_SAVE_PERM"
                    class="small secondary"
                    @click="openEdit(row)"
                  >
                    编辑单头</button
                  ><button
                    v-if="[1, 2].includes(Number(row.status))"
                    v-perm="ORDER_JUDGE_PERM"
                    class="small primary"
                    @click="openJudge(row)"
                  >
                    录入并判定</button
                  ><button
                    v-if="Number(row.result) === 2 && !row.ncr_no"
                    v-perm="ORDER_JUDGE_PERM"
                    class="small danger"
                    @click="transferNcr(row)"
                  >
                    转 NCR
                  </button></view
                >
              </td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="10" class="muted empty">暂无 IQC 检验单</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button></view
      ><view v-if="orderModal" class="modal-mask"
        ><view class="modal"
          ><view class="modal-title">{{ orderForm.id ? '编辑 IQC 检验单' : 'IQC 开单' }}</view
          ><view class="inspection-form-body"><view class="form-grid"
            ><view v-if="!orderForm.id" class="form-item full"
              ><label>来料批次 *</label
              ><select v-model="orderForm.lot_id" class="select">
                <option value="">选择待检批次</option>
                <option v-for="lot in pendingLots" :key="lot.id" :value="lot.id">{{ lotLabel(lot) }}</option>
              </select></view
            ><view class="form-item"
              ><label>检验日期</label><input v-model="orderForm.inspect_date" class="input" type="date" /></view
            ><view class="form-item"><label>备注</label><input v-model="orderForm.remark" class="input" /></view></view
          ><view class="hint">开单时系统按物料当前生效 SIP 生成检验项目，并按批量自动匹配抽样方案。</view
          ></view><view class="modal-actions"
            ><button class="secondary" @click="orderModal = false">取消</button
            ><button class="primary" :disabled="saving" @click="saveOrder">
              {{ saving ? '处理中' : '保存并录入' }}
            </button></view
          ></view
        ></view
      ><view v-if="judgeModal && currentJudge" class="modal-mask"
        ><view class="modal wide"
          ><view class="modal-title">{{ currentJudge.order_no }} · 检验录入</view
          ><view class="inspection-form-body"><view class="judge-meta"
            ><text>物料 {{ currentJudge.material_code }} {{ currentJudge.material_name }}</text
            ><text>批量 {{ currentJudge.order_qty }}</text></view
          ><view class="table-wrap"
            ><table class="table judge-table">
              <thead>
                <tr>
                  <th>检验项目</th>
                  <th>判定方式</th>
                  <th>规格/抽样</th>
                  <th>实测值</th>
                  <th>检验数量</th>
                  <th>不良数量</th>
                  <th>备注</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in judgeResults" :key="row.standard_item_id">
                  <td>
                    <view class="strong">{{ row.item_name }}</view><view class="sub">{{ row.item_code }}</view>
                  </td>
                  <td>{{ row.judge_type === 1 ? '计量' : '计数' }}</td>
                  <td>
                    <view v-if="row.judge_type === 1">LSL {{ row.lsl || '-' }} / USL {{ row.usl || '-' }}</view
                    ><view v-else
                      >{{ row.sample_plan_code || '无抽样方案'
                      }}<view class="sub">Ac {{ row.ac ?? '-' }} / Re {{ row.re ?? '-' }}</view></view
                    >
                  </td>
                  <td>
                    <input
                      v-if="row.judge_type === 1"
                      v-model="row.measured_value"
                      class="input micro"
                      placeholder="实测值"
                    /><text v-else class="muted">按不良数</text>
                  </td>
                  <td><input v-model="row.qty_inspected" class="input micro" type="digit" /></td>
                  <td><input v-model="row.qty_defect" class="input micro" type="digit" /></td>
                  <td><input v-model="row.remark" class="input note" placeholder="可选" /></td>
                </tr>
              </tbody></table></view
          ><view class="form-item judge-remark"
            ><label>整单备注</label><input v-model="judgeForm.remark" class="input" /></view
          ></view><view v-if="error" class="error" role="alert">{{ error }}</view
          ><view class="modal-actions"
            ><button class="secondary" @click="judgeModal = false">取消</button
            ><button class="primary" :disabled="saving" @click="submitJudge">
              {{ saving ? '判定中' : '提交并由系统判定' }}
            </button></view
          ></view
        ></view
      ><view v-if="detailModal && currentDetail" class="modal-mask"
        ><view class="modal wide"
          ><view class="modal-title">{{ currentDetail.order_no }} · {{ resultText(currentDetail.result) }}</view
          ><view class="inspection-form-body"><view class="detail-meta"
            ><view
              ><span class="muted">来料批次</span><view>{{ currentDetail.lot_no }}</view></view
            ><view
              ><span class="muted">物料</span
              ><view>{{ currentDetail.material_code }} {{ currentDetail.material_name }}</view></view
            ><view
              ><span class="muted">供应商</span><view>{{ currentDetail.supplier_name }}</view></view
            ><view
              ><span class="muted">NCR</span><view>{{ currentDetail.ncr_no || '-' }}</view></view
            ></view
          ><view class="table-wrap"
            ><table class="table">
              <thead>
                <tr>
                  <th>检验项目</th>
                  <th>规格</th>
                  <th>实测值</th>
                  <th>检验/不良</th>
                  <th>单项判定</th>
                  <th>备注</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in currentDetail.results" :key="item.id">
                  <td>{{ item.item_code }} {{ item.item_name }}</td>
                  <td>
                    {{
                      Number(item.judge_type) === 1
                        ? `${item.lsl || '-'} ~ ${item.usl || '-'}`
                        : `${item.sample_plan_code || '全检'}`
                    }}
                  </td>
                  <td>{{ item.measured_value || '-' }}</td>
                  <td>{{ item.qty_inspected }} / {{ item.qty_defect }}</td>
                  <td>
                    <span class="result" :class="resultClass(item.judge)">{{
                      item.judge === 1 ? '合格' : item.judge === 2 ? '不合格' : '-'
                    }}</span>
                  </td>
                  <td>{{ item.remark || '-' }}</td>
                </tr>
              </tbody>
            </table></view
          ><view v-if="currentDetail.defects?.length" class="defects"
            ><view class="section-title">不良记录</view
            ><view v-for="defect in currentDetail.defects" :key="defect.id" class="defect-line"
              >{{ defect.defect_desc }} · 数量 {{ defect.defect_qty }}</view
            ></view
          ></view><view class="modal-actions"><button class="secondary" @click="detailModal = false">关闭</button></view></view
        ></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.summary {
  margin-left: auto;
}
.strong {
  font-weight: 650;
}
.sub {
  color: #7a8699;
  font-size: 12px;
  margin-top: 3px;
}
.empty {
  text-align: center;
  padding: 36px;
}
.result {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  background: #f2f4f7;
  color: #667085;
  font-size: 12px;
}
.result.ok {
  background: #e9f8ef;
  color: #16864b;
}
.result.bad {
  background: #fff0f0;
  color: #d33b3b;
}
.result.concession {
  background: #fff7e6;
  color: #b66a00;
}
.small {
  padding: 5px 9px;
  font-size: 12px;
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  margin-bottom: 18px;
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}
.full {
  grid-column: 1 / -1;
}
.wide {
  width: min(1180px, 96vw);
}
.hint {
  margin-top: 14px;
  padding: 10px 12px;
  border-radius: 8px;
  background: #f4f8ff;
  color: #50627f;
}
.judge-meta {
  display: flex;
  gap: 20px;
  color: #50627f;
  margin-bottom: 12px;
}
.judge-table {
  min-width: 920px;
}
.micro {
  width: 96px;
  min-width: 96px;
}
.note {
  width: 140px;
  min-width: 140px;
}
.judge-remark {
  margin-top: 16px;
}
.detail-meta {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}
.defects {
  margin-top: 18px;
  padding: 14px;
  border-radius: 9px;
  background: #fff8f8;
  color: #8f3535;
}
.section-title {
  font-size: 15px;
  font-weight: 700;
  margin-bottom: 8px;
}
.defect-line {
  margin-top: 6px;
}
/* #ifdef H5 */
.iqc-orders .page-card {
  box-shadow: none;
}
.iqc-orders .inspection-list {
  border-radius: 4px;
}
.iqc-orders .inspection-list th {
  background: #eaf0ef !important;
}
.iqc-orders .inspection-list td {
  border-bottom-color: var(--qms-border);
}
.iqc-orders.inspection-workspace .inspection-list tbody tr:nth-child(even) td {
  background: var(--qms-surface);
}
.iqc-orders.inspection-workspace .inspection-list tbody tr:hover td {
  background: var(--qms-surface-muted);
}
.order-code {
  font-family: Consolas, 'Courier New', monospace;
  white-space: nowrap;
}
.order-quantity {
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.iqc-orders.inspection-workspace .inspection-status,
.iqc-orders .result {
  padding: 2px 7px;
  border-radius: 3px;
  background: #edf0f1;
  color: var(--qms-text-secondary);
}
.iqc-orders.inspection-workspace .inspection-status[data-status='1'],
.iqc-orders .result.concession {
  background: var(--qms-warning-soft);
  color: var(--qms-warning-ink);
}
.iqc-orders.inspection-workspace .inspection-status[data-status='2'] {
  background: var(--qms-primary-soft);
  color: var(--qms-primary-hover);
}
.iqc-orders.inspection-workspace .inspection-status[data-status='3'] {
  background: #edf0f1;
  color: var(--qms-text-secondary);
}
.iqc-orders .result.ok {
  background: var(--qms-success-soft);
  color: var(--qms-success-ink);
}
.iqc-orders .result.bad {
  background: var(--qms-danger-soft);
  color: var(--qms-danger-ink);
}
/* #endif */
@media (max-width: 760px) {
  .detail-meta {
    grid-template-columns: 1fr 1fr;
  }
}
</style>

<style src="../../../styles/inspection.css"></style>
