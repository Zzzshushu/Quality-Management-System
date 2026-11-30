<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { fqcApi } from '../../api/fqc';
import { baseDataApi } from '../../api/base';
import { standardApi } from '../../api/std';

const FQC_JUDGE_PERM = 'fqc:order:judge';
const OQC_JUDGE_PERM = 'oqc:ship:judge';

const activeTab = ref('fqc');
const products = ref([]);
const processes = ref([]);

const fqcRows = ref([]);
const fqcTotal = ref(0);
const fqcPage = ref(1);
const fqcPageSize = ref(20);
const fqcFilters = reactive({ keyword: '', status: '', result: '' });
const fqcError = ref('');

const oqcRows = ref([]);
const oqcTotal = ref(0);
const oqcPage = ref(1);
const oqcPageSize = ref(20);
const oqcFilters = reactive({ keyword: '', status: '', result: '' });
const oqcError = ref('');

const modalOpen = ref(false);
const modalMode = ref('fqc-create');
const modalReadOnly = ref(false);
const modalSaving = ref(false);
const modalLoading = ref(false);
const modalError = ref('');
const currentOrder = ref(null);
const resultRows = ref([]);
const form = reactive(emptyForm());

const fqcPages = computed(() => Math.max(1, Math.ceil(fqcTotal.value / fqcPageSize.value)));
const oqcPages = computed(() => Math.max(1, Math.ceil(oqcTotal.value / oqcPageSize.value)));
const pendingFqc = computed(() => fqcRows.value.filter((row) => Number(row.status) < 3).length);
const pendingOqc = computed(() => oqcRows.value.filter((row) => Number(row.status) < 3).length);
const modalTitle = computed(() => {
  if (modalMode.value === 'oqc-judge') return `OQC 出货判定 · ${form.order_no}`;
  if (modalMode.value === 'fqc-view') return `FQC 检验结果 · ${form.order_no}`;
  return '新建并判定 FQC';
});

function localDate() {
  const date = new Date();
  const pad = (value) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function emptyForm() {
  return {
    id: null,
    order_no: '',
    work_order_no: '',
    product_id: '',
    process_id: '',
    workshop: '',
    order_qty: '',
    inspect_date: localDate(),
    remark: ''
  };
}

function statusText(status) {
  return { 1: '待检', 2: '检验中', 3: '已完成', 4: '已关闭' }[Number(status)] || '-';
}

function resultText(result) {
  return { 1: '合格', 2: '不合格', 3: '让步' }[Number(result)] || '-';
}

function actionText(row) {
  if (row.next_action === 'RELEASED') return '允许放行';
  if (row.next_action === 'REWORK_OR_NCR') return '禁止放行 / 转 NCR';
  if (row.next_action === 'OQC_PENDING') return '待 OQC 检验';
  if (row.next_action === 'OQC_REQUIRED') return '待生成 OQC';
  return '待 FQC 判定';
}

function resultClass(result) {
  const value = Number(result);
  return value === 1 ? 'ok' : value === 2 ? 'bad' : value === 3 ? 'warn' : '';
}

function statusClass(status) {
  return Number(status) === 3 ? 'ok' : Number(status) < 3 ? 'wait' : 'closed';
}

function showTab(tab) {
  activeTab.value = tab;
  modalOpen.value = false;
}

async function loadOptions() {
  const [productResult, processResult] = await Promise.all([
    baseDataApi.list('product', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('process', { page: 1, page_size: 100, status: 1 })
  ]);
  products.value = productResult.list || [];
  processes.value = processResult.list || [];
}

async function loadFqc() {
  fqcError.value = '';
  try {
    const result = await fqcApi.fqcOrders({
      page: fqcPage.value,
      page_size: fqcPageSize.value,
      ...fqcFilters
    });
    fqcRows.value = result.list || [];
    fqcTotal.value = result.total || 0;
  } catch (error) {
    fqcError.value = error.message;
  }
}

async function loadOqc() {
  oqcError.value = '';
  try {
    const result = await fqcApi.oqcShipments({
      page: oqcPage.value,
      page_size: oqcPageSize.value,
      ...oqcFilters
    });
    oqcRows.value = result.list || [];
    oqcTotal.value = result.total || 0;
  } catch (error) {
    oqcError.value = error.message;
  }
}

function applyProcessWorkshop() {
  const process = processes.value.find((item) => Number(item.id) === Number(form.process_id));
  if (process?.workshop) form.workshop = process.workshop;
}

function resetModal() {
  Object.assign(form, emptyForm());
  currentOrder.value = null;
  resultRows.value = [];
  modalError.value = '';
}

function openFqcCreate() {
  resetModal();
  modalMode.value = 'fqc-create';
  modalReadOnly.value = false;
  modalOpen.value = true;
}

function mapResultRows(results) {
  return (results || []).map((item) => ({
    standard_item_id: Number(item.standard_item_id),
    item_code: item.item_code || '',
    item_name: item.item_name || '',
    judge_type: Number(item.judge_type || 1),
    lsl: item.lsl,
    usl: item.usl,
    target: item.target,
    sample_plan_code: item.sample_plan_code || '',
    ac: item.ac,
    re: item.re,
    measured_value: item.measured_value || '',
    qty_inspected: item.qty_inspected || '',
    qty_defect: item.qty_defect ?? '0',
    remark: item.remark || '',
    judge: item.judge
  }));
}

function openFqcView(row) {
  resetModal();
  currentOrder.value = row;
  modalMode.value = 'fqc-view';
  modalReadOnly.value = true;
  Object.assign(form, {
    id: row.id,
    order_no: row.order_no,
    work_order_no: row.work_order_no || '',
    product_id: row.product_id || '',
    process_id: row.process_id || '',
    workshop: row.workshop || '',
    order_qty: row.order_qty || '',
    inspect_date: row.inspect_date || localDate(),
    remark: row.remark || ''
  });
  resultRows.value = mapResultRows(row.results);
  modalOpen.value = true;
}

function openOqcJudge(row) {
  resetModal();
  currentOrder.value = row;
  modalMode.value = 'oqc-judge';
  modalReadOnly.value = Number(row.status) >= 3;
  Object.assign(form, {
    id: row.id,
    order_no: row.order_no,
    work_order_no: row.work_order_no || '',
    product_id: row.product_id || '',
    process_id: row.process_id || '',
    workshop: row.workshop || '',
    order_qty: row.order_qty || '',
    inspect_date: row.inspect_date || localDate(),
    remark: row.remark || ''
  });
  resultRows.value = mapResultRows(row.results);
  modalOpen.value = true;
}

async function loadFqcSip() {
  modalError.value = '';
  if (!form.product_id || !form.order_qty) {
    modalError.value = '请先选择产品并填写成品数量';
    return;
  }
  modalLoading.value = true;
  try {
    let standards = await standardApi.standards({
      page: 1,
      page_size: 10,
      std_type: 2,
      target_id: form.product_id,
      status: 2
    });
    if (!(standards.list || []).length && form.process_id) {
      standards = await standardApi.standards({
        page: 1,
        page_size: 10,
        std_type: 3,
        target_id: form.process_id,
        status: 2
      });
    }
    const standard = (standards.list || [])[0];
    if (!standard) throw new Error('产品/工序没有当前生效的 SIP');
    const detail = await standardApi.detail(standard.id);
    const orderQty = Number(form.order_qty);
    resultRows.value = (detail.items || []).map((item) => {
      const planSize = Number(item.sample_size || orderQty);
      const inspected = Math.min(orderQty, planSize > 0 ? planSize : orderQty);
      return {
        standard_item_id: Number(item.id),
        item_code: item.item_code || '',
        item_name: item.item_name || '',
        judge_type: Number(item.judge_type || 1),
        lsl: item.lsl,
        usl: item.usl,
        target: item.target,
        sample_plan_code: item.sample_plan_code || '',
        ac: item.ac,
        re: item.re,
        measured_value: '',
        qty_inspected: String(inspected),
        qty_defect: '0',
        remark: '',
        judge: null
      };
    });
    uni.showToast({ title: `已加载 ${resultRows.value.length} 项 SIP`, icon: 'none' });
  } catch (error) {
    modalError.value = error.message;
  } finally {
    modalLoading.value = false;
  }
}

function validateResults() {
  if (!resultRows.value.length) return '请先加载 SIP 检验明细';
  for (const row of resultRows.value) {
    if (!row.qty_inspected || Number(row.qty_inspected) <= 0)
      return `${row.item_name || '检验项目'}的检验数量必须大于 0`;
    if (row.judge_type === 1 && row.measured_value === '') return `${row.item_name || '计量项目'}必须录入实测值`;
  }
  return '';
}

function payloadResults() {
  return resultRows.value.map((row) => ({
    standard_item_id: row.standard_item_id,
    measured_value: row.measured_value,
    qty_inspected: String(row.qty_inspected),
    qty_defect: String(row.qty_defect || 0),
    remark: row.remark
  }));
}

async function submitModal() {
  modalError.value = '';
  if (modalReadOnly.value) return;
  const resultError = validateResults();
  if (resultError) {
    modalError.value = resultError;
    return;
  }
  modalSaving.value = true;
  try {
    let saved;
    if (modalMode.value === 'fqc-create') {
      if (!form.work_order_no || !form.product_id || !form.order_qty || !form.workshop) {
        throw new Error('请完整填写工单号、产品、成品数量和车间/产线');
      }
      saved = await fqcApi.judgeFqc({
        work_order_no: form.work_order_no,
        product_id: Number(form.product_id),
        process_id: form.process_id ? Number(form.process_id) : undefined,
        workshop: form.workshop,
        order_qty: String(form.order_qty),
        inspect_date: form.inspect_date,
        remark: form.remark,
        results: payloadResults()
      });
      await Promise.all([loadFqc(), loadOqc()]);
    } else {
      saved = await fqcApi.judgeOqc({
        order_id: form.id,
        remark: form.remark,
        results: payloadResults()
      });
      await Promise.all([loadFqc(), loadOqc()]);
    }
    modalOpen.value = false;
    const title = saved.released ? 'OQC 合格，允许放行' : saved.result === 2 ? '不合格，已拦截并转 NCR' : '判定完成';
    uni.showToast({ title, icon: saved.result === 2 ? 'none' : 'success' });
  } catch (error) {
    modalError.value = error.message;
  } finally {
    modalSaving.value = false;
  }
}

onMounted(async () => {
  await Promise.all([loadOptions(), loadFqc(), loadOqc()]);
});
</script>
<template>
  <AppShell workspace-layout class="inspection-workspace"
    ><view class="module-head"
      ><view
        ><view class="eyebrow">M06 · FINAL & OUTGOING QUALITY</view
        ><view class="module-title">FQC/OQC 成品检验与出货放行</view
        ><view class="module-sub">成品下线检验 → 服务端 SIP 判定 → 出货抽检 → 放行或转 NCR 返工</view></view
      ><view class="head-stats"
        ><view class="head-stat"
          ><text class="stat-number">{{ pendingFqc }}</text
          ><text class="stat-label">当前页 FQC 待判定</text></view
        ><view class="head-stat danger-stat"
          ><text class="stat-number">{{ pendingOqc }}</text
          ><text class="stat-label">当前页 OQC 待放行</text></view
        ></view
      ></view
    ><view class="tabs"
      ><view class="tab" :class="activeTab === 'fqc' ? 'active' : ''" @click="showTab('fqc')">FQC 成品最终检验</view
      ><view class="tab" :class="activeTab === 'oqc' ? 'active' : ''" @click="showTab('oqc')"
        >OQC 出货检验与放行</view
      ></view
    ><view v-if="activeTab === 'fqc'" class="page-card"
      ><view class="toolbar"
        ><input
          v-model="fqcFilters.keyword"
          class="input"
          placeholder="FQC单号 / 工单号 / 产线"
          @confirm="
            fqcPage = 1;
            loadFqc();
          "
        /><select
          v-model="fqcFilters.status"
          class="select"
          @change="
            fqcPage = 1;
            loadFqc();
          "
        >
          <option value="">全部状态</option>
          <option value="1">待检</option>
          <option value="2">检验中</option>
          <option value="3">已完成</option>
          <option value="4">已关闭</option></select
        ><select
          v-model="fqcFilters.result"
          class="select"
          @change="
            fqcPage = 1;
            loadFqc();
          "
        >
          <option value="">全部结论</option>
          <option value="1">合格</option>
          <option value="2">不合格</option></select
        ><button
          class="secondary"
          @click="
            fqcPage = 1;
            loadFqc();
          "
        >
          查询</button
        ><button v-perm="FQC_JUDGE_PERM" class="primary" @click="openFqcCreate">新建并判定 FQC</button></view
      ><view v-if="fqcError" class="error">{{ fqcError }}</view
      ><view class="table-wrap inspection-list" tabindex="0" role="region" aria-label="检验列表，可横向滚动"
        ><table class="table fqc-table">
          <thead>
            <tr>
              <th>FQC 检验单</th>
              <th>工单号</th>
              <th>产品 / 工序</th>
              <th>车间/产线</th>
              <th>数量</th>
              <th>状态</th>
              <th>结论</th>
              <th>OQC / 流转</th>
              <th>NCR</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in fqcRows" :key="row.id">
              <td>
                <view class="strong">{{ row.order_no }}</view><view class="sub"
                  >{{ row.inspect_date }} · {{ row.inspector_name || '-' }}</view
                >
              </td>
              <td class="strong">{{ row.work_order_no || '-' }}</td>
              <td>
                {{ row.product_code }} {{ row.product_name
                }}<view class="sub">{{ row.process_code || '-' }} {{ row.process_name || '' }}</view>
              </td>
              <td>{{ row.workshop || '-' }}</td>
              <td>
                {{ row.order_qty }}<view class="sub">抽检 {{ row.sample_qty }}</view>
              </td>
              <td>
                <span class="badge status" :class="statusClass(row.status)">{{ statusText(row.status) }}</span>
              </td>
              <td>
                <span v-if="row.result" class="badge" :class="resultClass(row.result)">{{
                  resultText(row.result)
                }}</span><text v-else class="muted">待判定</text>
              </td>
              <td>
                <view v-if="row.oqc_order_no" class="strong">{{ row.oqc_order_no }}</view><view v-else class="muted"
                  >未生成 OQC</view
                ><view class="sub">{{ actionText(row) }}</view>
              </td>
              <td>
                <text v-if="row.ncr_no" class="ncr-text">{{ row.ncr_no }}</text><text v-else class="muted">-</text>
              </td>
              <td>
                <button class="small secondary" @click="openFqcView(row)">
                  {{ Number(row.status) < 3 ? '判定' : '查看' }}
                </button>
              </td>
            </tr>
            <tr v-if="!fqcRows.length">
              <td colspan="10" class="muted empty">暂无 FQC 成品检验单</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button
          class="secondary"
          :disabled="fqcPage <= 1"
          @click="
            fqcPage--;
            loadFqc();
          "
        >
          上一页</button
        ><text>{{ fqcPage }} / {{ fqcPages }}</text
        ><button
          class="secondary"
          :disabled="fqcPage >= fqcPages"
          @click="
            fqcPage++;
            loadFqc();
          "
        >
          下一页
        </button></view
      ></view
    ><view v-else class="page-card"
      ><view class="toolbar"
        ><input
          v-model="oqcFilters.keyword"
          class="input"
          placeholder="OQC单号 / 工单号 / 产线"
          @confirm="
            oqcPage = 1;
            loadOqc();
          "
        /><select
          v-model="oqcFilters.status"
          class="select"
          @change="
            oqcPage = 1;
            loadOqc();
          "
        >
          <option value="">全部状态</option>
          <option value="1">待检</option>
          <option value="2">检验中</option>
          <option value="3">已完成</option>
          <option value="4">已关闭</option></select
        ><select
          v-model="oqcFilters.result"
          class="select"
          @change="
            oqcPage = 1;
            loadOqc();
          "
        >
          <option value="">全部结论</option>
          <option value="1">合格 / 放行</option>
          <option value="2">不合格 / 拦截</option></select
        ><button
          class="secondary"
          @click="
            oqcPage = 1;
            loadOqc();
          "
        >
          查询
        </button></view
      ><view v-if="oqcError" class="error">{{ oqcError }}</view
      ><view class="table-wrap inspection-list" tabindex="0" role="region" aria-label="检验列表，可横向滚动"
        ><table class="table oqc-table">
          <thead>
            <tr>
              <th>OQC 检验单</th>
              <th>FQC 来源</th>
              <th>工单号</th>
              <th>产品 / 工序</th>
              <th>产线</th>
              <th>数量</th>
              <th>状态</th>
              <th>结论</th>
              <th>放行判定</th>
              <th>NCR</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in oqcRows" :key="row.id">
              <td>
                <view class="strong">{{ row.order_no }}</view><view class="sub"
                  >{{ row.inspect_date }} · {{ row.inspector_name || '-' }}</view
                >
              </td>
              <td class="strong">{{ row.fqc_order_no || '-' }}</td>
              <td>{{ row.work_order_no || '-' }}</td>
              <td>
                {{ row.product_code }} {{ row.product_name
                }}<view class="sub">{{ row.process_code || '-' }} {{ row.process_name || '' }}</view>
              </td>
              <td>{{ row.workshop || '-' }}</td>
              <td>
                {{ row.order_qty }}<view class="sub">抽检 {{ row.sample_qty }}</view>
              </td>
              <td>
                <span class="badge status" :class="statusClass(row.status)">{{ statusText(row.status) }}</span>
              </td>
              <td>
                <span v-if="row.result" class="badge" :class="resultClass(row.result)">{{
                  resultText(row.result)
                }}</span><text v-else class="muted">待判定</text>
              </td>
              <td>
                <span v-if="row.released" class="badge ok">允许放行</span
                ><span v-else-if="Number(row.result) === 2" class="badge bad">禁止放行</span
                ><span v-else class="badge wait">待 OQC 判定</span>
              </td>
              <td>
                <text v-if="row.ncr_no" class="ncr-text">{{ row.ncr_no }}</text><text v-else class="muted">-</text>
              </td>
              <td>
                <button v-perm="OQC_JUDGE_PERM" class="small secondary" @click="openOqcJudge(row)">
                  {{ Number(row.status) < 3 ? '出货判定' : '查看' }}
                </button>
              </td>
            </tr>
            <tr v-if="!oqcRows.length">
              <td colspan="11" class="muted empty">暂无 OQC 出货检验单，FQC 合格后自动生成</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button
          class="secondary"
          :disabled="oqcPage <= 1"
          @click="
            oqcPage--;
            loadOqc();
          "
        >
          上一页</button
        ><text>{{ oqcPage }} / {{ oqcPages }}</text
        ><button
          class="secondary"
          :disabled="oqcPage >= oqcPages"
          @click="
            oqcPage++;
            loadOqc();
          "
        >
          下一页
        </button></view
      ></view
    ><view v-if="modalOpen" class="modal-mask" @click.self="modalOpen = false"
      ><view class="modal wide"
        ><view class="modal-title">{{ modalTitle }}</view
        ><view class="inspection-form-body"><view class="flow-note"
          ><text>检验数量按 SIP 抽样方案预填，单项与整单结论均由服务端重新计算。</text
          ><text v-if="modalMode === 'oqc-judge'"
            >OQC 必须来源于已通过的 FQC；不合格将自动生成 NCR 并禁止放行。</text
          ></view
        ><view class="form-grid"
          ><view class="form-item"
            ><label>工单号 *</label
            ><input
              v-model="form.work_order_no"
              class="input"
              :disabled="modalReadOnly || modalMode === 'oqc-judge'"
              placeholder="例如 WO20261128001" /></view
          ><view class="form-item"
            ><label>检验日期</label
            ><input v-model="form.inspect_date" class="input" type="date" :disabled="modalReadOnly" /></view
          ><view class="form-item"
            ><label>产品 *</label
            ><select v-model="form.product_id" class="select" :disabled="modalReadOnly || modalMode === 'oqc-judge'">
              <option value="">选择产品</option>
              <option v-for="item in products" :key="item.id" :value="item.id">
                {{ item.product_code }} {{ item.product_name }}
              </option>
            </select></view
          ><view class="form-item"
            ><label>工序</label
            ><select
              v-model="form.process_id"
              class="select"
              :disabled="modalReadOnly || modalMode === 'oqc-judge'"
              @change="applyProcessWorkshop"
            >
              <option value="">选择工序</option>
              <option v-for="item in processes" :key="item.id" :value="item.id">
                {{ item.process_code }} {{ item.process_name }}
              </option>
            </select></view
          ><view class="form-item"
            ><label>车间/产线 *</label
            ><input
              v-model="form.workshop"
              class="input"
              :disabled="modalReadOnly || modalMode === 'oqc-judge'"
              placeholder="例如总装 A 线" /></view
          ><view class="form-item"
            ><label>成品数量 *</label
            ><input
              v-model="form.order_qty"
              class="input"
              type="number"
              :disabled="modalReadOnly || modalMode === 'oqc-judge'"
              placeholder="送检成品数量" /></view
          ><view class="form-item full"
            ><label>备注</label
            ><input
              v-model="form.remark"
              class="input"
              :disabled="modalReadOnly"
              placeholder="批次、包装或其他说明" /></view></view
        ><view v-if="modalMode === 'fqc-create'" class="sip-actions"
          ><button class="secondary" :disabled="modalLoading" @click="loadFqcSip">
            {{ modalLoading ? '加载中' : '加载生效 SIP 明细' }}</button
          ><text class="muted">优先匹配产品 SIP，未配置时匹配工序 SIP。</text></view
        ><view v-if="resultRows.length" class="result-section"
          ><view class="section-head"
            ><view class="section-title">SIP 检验明细</view
            ><text class="muted">计量型填写实测值；计数型填写不良数</text></view
          ><view class="table-wrap"
            ><table class="table result-table">
              <thead>
                <tr>
                  <th>检验项目</th>
                  <th>规格/依据</th>
                  <th>抽样方案</th>
                  <th>实测值</th>
                  <th>检验数量</th>
                  <th>不良数</th>
                  <th>备注</th>
                  <th>单项判定</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in resultRows" :key="row.standard_item_id">
                  <td>
                    <view class="strong">{{ row.item_code }}</view><view class="sub">{{ row.item_name }}</view>
                  </td>
                  <td class="spec">
                    {{ row.judge_type === 1 ? `${row.lsl ?? '-'} ~ ${row.usl ?? '-'}` : '计数判定' }}
                  </td>
                  <td>
                    {{ row.sample_plan_code || '全检'
                    }}<view v-if="row.ac !== null" class="sub">Ac {{ row.ac }} / Re {{ row.re }}</view>
                  </td>
                  <td>
                    <input
                      v-model="row.measured_value"
                      class="grid-input"
                      :disabled="modalReadOnly || row.judge_type === 2"
                      :placeholder="row.judge_type === 1 ? '必填' : '-'"
                    />
                  </td>
                  <td>
                    <input v-model="row.qty_inspected" class="grid-input" type="number" :disabled="modalReadOnly" />
                  </td>
                  <td>
                    <input
                      v-model="row.qty_defect"
                      class="grid-input"
                      type="number"
                      :disabled="modalReadOnly || row.judge_type === 1"
                    />
                  </td>
                  <td><input v-model="row.remark" class="grid-input" :disabled="modalReadOnly" /></td>
                  <td>
                    <span v-if="row.judge" class="badge" :class="resultClass(row.judge)">{{
                      resultText(row.judge)
                    }}</span><text v-else class="muted">待算</text>
                  </td>
                </tr>
              </tbody>
            </table></view
          ></view
        ><view v-if="modalError" class="error">{{ modalError }}</view
        ><view v-if="currentOrder?.ncr_no" class="ncr-panel"
          >关联 NCR：<text class="strong">{{ currentOrder.ncr_no }}</text></view
        ></view><view class="modal-actions"
          ><button class="secondary" @click="modalOpen = false">{{ modalReadOnly ? '关闭' : '取消' }}</button
          ><button v-if="!modalReadOnly" class="primary" :disabled="modalSaving" @click="submitModal">
            {{ modalSaving ? '提交中' : modalMode === 'oqc-judge' ? '提交出货判定' : '提交 FQC 判定' }}
          </button></view
        ></view
      ></view
    ></AppShell
  >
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
  background: radial-gradient(circle at 78% 15%, #23a28f 0, transparent 28%), linear-gradient(120deg, #102b37, #155a70);
}
.eyebrow {
  color: #9bd8d1;
  font-size: 11px;
  letter-spacing: 1.6px;
}
.module-title {
  margin: 8px 0;
  font-size: 25px;
  font-weight: 750;
}
.module-sub {
  color: #d0e8e8;
}
.head-stats {
  display: flex;
  gap: 12px;
}
.head-stat {
  min-width: 128px;
  padding: 12px 14px;
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.1);
  text-align: right;
}
.danger-stat {
  background: rgba(255, 116, 116, 0.16);
}
.stat-number {
  display: block;
  font-size: 26px;
  font-weight: 800;
}
.stat-label {
  color: #c7e2e2;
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
  background: #e7eef9;
  color: #52627a;
  cursor: pointer;
}
.tab.active {
  background: #0d7c73;
  color: #fff;
  box-shadow: 0 5px 16px rgba(13, 124, 115, 0.22);
}
.toolbar .primary {
  background: #0d7c73;
}
.table-wrap {
  overflow-x: auto;
}
.fqc-table {
  min-width: 1240px;
}
.oqc-table {
  min-width: 1360px;
}
.strong {
  font-weight: 650;
}
.sub {
  color: #7a8699;
  font-size: 12px;
  margin-top: 3px;
}
.muted {
  color: #8893a4;
}
.empty {
  text-align: center;
  padding: 38px;
}
.badge {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 12px;
  background: #eef4ff;
  color: #1769e0;
  white-space: nowrap;
}
.badge.ok {
  background: #e8f8ef;
  color: #16864b;
}
.badge.bad {
  background: #fff0f0;
  color: #d33b3b;
}
.badge.warn,
.badge.wait {
  background: #fff7e6;
  color: #b66a00;
}
.badge.closed {
  background: #eef1f5;
  color: #667085;
}
.ncr-text {
  color: #c73535;
  font-weight: 650;
}
.small {
  padding: 5px 9px;
  font-size: 12px;
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  margin-bottom: 14px;
}
.wide {
  width: min(1240px, 96vw);
}
.flow-note {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 18px;
  padding: 11px 13px;
  margin-bottom: 16px;
  border-radius: 8px;
  background: #eff9f7;
  color: #466b68;
  font-size: 12px;
}
.full {
  grid-column: 1 / -1;
}
.sip-actions {
  display: flex;
  gap: 12px;
  align-items: center;
  margin-top: 16px;
}
.result-section {
  margin-top: 20px;
  padding-top: 17px;
  border-top: 1px solid #edf0f5;
}
.section-head {
  display: flex;
  justify-content: space-between;
  gap: 15px;
  align-items: baseline;
  margin-bottom: 10px;
}
.section-title {
  font-size: 16px;
  font-weight: 700;
}
.result-table {
  min-width: 1100px;
}
.spec {
  max-width: 150px;
}
.grid-input {
  width: 100%;
  min-width: 78px;
  border: 1px solid #dce2eb;
  border-radius: 6px;
  padding: 6px 7px;
  background: #fff;
}
.ncr-panel {
  margin-top: 15px;
  padding: 10px 13px;
  border-radius: 8px;
  background: #fff1f1;
  color: #b52f3b;
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}
@media (max-width: 760px) {
  .module-head {
    align-items: flex-start;
    flex-direction: column;
  }
  .head-stat {
    text-align: left;
  }
  .tabs {
    overflow-x: auto;
  }
  .section-head,
  .sip-actions {
    align-items: flex-start;
    flex-direction: column;
  }
}
</style>

<style src="../../styles/inspection.css"></style>
