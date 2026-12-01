<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { baseDataApi } from '../../../api/base';
import { iqcApi } from '../../../api/iqc';

const LOT_SAVE_PERM = 'iqc:lot:save';
const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const error = ref('');
const saving = ref(false);
const modal = ref(false);
const suppliers = ref([]);
const materials = ref([]);
const filters = reactive({ keyword: '', lot_status: '' });
const form = reactive(emptyForm());
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));

function emptyForm() {
  return {
    id: null,
    lot_no: '',
    supplier_id: '',
    material_id: '',
    po_no: '',
    qty: '',
    arrival_date: new Date().toISOString().slice(0, 10),
    warehouse: '',
    remark: ''
  };
}

function statusText(status) {
  return { 1: '待检', 2: '检验中', 3: '合格', 4: '不合格', 5: '特采' }[Number(status)] || '-';
}

function statusClass(status) {
  const value = Number(status);
  if (value === 3) return 'ok';
  if (value === 4) return 'bad';
  if (value === 2) return 'doing';
  return '';
}

async function load() {
  error.value = '';
  try {
    const result = await iqcApi.lots({ page: page.value, page_size: pageSize.value, ...filters });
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

async function loadOptions() {
  const [supplierResult, materialResult] = await Promise.all([
    baseDataApi.list('supplier', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('material', { page: 1, page_size: 100, status: 1 })
  ]);
  suppliers.value = supplierResult.list || [];
  materials.value = materialResult.list || [];
}

function openCreate() {
  Object.assign(form, emptyForm());
  error.value = '';
  modal.value = true;
}

function openEdit(row) {
  Object.assign(form, {
    id: row.id,
    lot_no: row.lot_no,
    supplier_id: row.supplier_id,
    material_id: row.material_id,
    po_no: row.po_no || '',
    qty: row.qty,
    arrival_date: row.arrival_date || '',
    warehouse: row.warehouse || '',
    remark: row.remark || ''
  });
  error.value = '';
  modal.value = true;
}

function applyMaterialSupplier() {
  const material = materials.value.find((item) => Number(item.id) === Number(form.material_id));
  if (material?.supplier_id) form.supplier_id = material.supplier_id;
}

function supplierLabel(row) {
  return `${row.supplier_code} ${row.supplier_name}`;
}

function materialLabel(row) {
  return `${row.material_code} ${row.material_name}${row.spec ? ` / ${row.spec}` : ''}`;
}

async function save() {
  error.value = '';
  if (!form.lot_no || !form.supplier_id || !form.material_id || !form.qty) {
    error.value = '批次号、供应商、物料和来料数量为必填项';
    return;
  }
  saving.value = true;
  try {
    await iqcApi.saveLot({
      ...form,
      id: form.id || undefined,
      supplier_id: Number(form.supplier_id),
      material_id: Number(form.material_id)
    });
    modal.value = false;
    await load();
    uni.showToast({ title: '保存成功', icon: 'success' });
  } catch (e) {
    error.value = e.message;
  } finally {
    saving.value = false;
  }
}

onMounted(async () => {
  try {
    await Promise.all([load(), loadOptions()]);
  } catch (e) {
    error.value = e.message;
  }
});
</script>
<template>
  <AppShell class="inspection-workspace lots-workspace"
    ><view class="page-card"
      ><view class="toolbar"
        ><input
          v-model="filters.keyword"
          class="input"
          placeholder="批次号 / 采购单号 / 仓库"
          @confirm="resetPageAndLoad()"
        /><select
          v-model="filters.lot_status"
          class="select"
          @change="
            page = 1;
            load();
          "
        >
          <option value="">全部状态</option>
          <option value="1">待检</option>
          <option value="2">检验中</option>
          <option value="3">合格</option>
          <option value="4">不合格</option>
          <option value="5">特采</option></select
        ><button class="secondary" @click="resetPageAndLoad()">查询</button
        ><button v-perm="LOT_SAVE_PERM" class="primary" @click="openCreate">登记来料批次</button
        ><view class="muted summary">共 {{ total }} 批</view></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap inspection-list" tabindex="0" role="region" aria-label="检验列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>批次号</th>
              <th>供应商</th>
              <th>物料</th>
              <th>采购单号</th>
              <th>数量</th>
              <th>到货日期</th>
              <th>仓库</th>
              <th>批次状态</th>
              <th>IQC 单</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td class="strong">{{ row.lot_no }}</td>
              <td>{{ row.supplier_name || '-' }}</td>
              <td>
                {{ row.material_code }}<view class="sub">{{ row.material_name }}</view>
              </td>
              <td>{{ row.po_no || '-' }}</td>
              <td>{{ row.qty }} {{ row.unit || '' }}</td>
              <td>{{ row.arrival_date || '-' }}</td>
              <td>{{ row.warehouse || '-' }}</td>
              <td>
                <span class="lot-status" :class="statusClass(row.lot_status)">{{ statusText(row.lot_status) }}</span>
              </td>
              <td>
                <text v-if="row.order_no">{{ row.order_no }}</text><text v-else class="muted">未开单</text>
              </td>
              <td>
                <button
                  v-if="Number(row.lot_status) === 1 && !row.order_id"
                  v-perm="LOT_SAVE_PERM"
                  class="small secondary"
                  @click="openEdit(row)"
                >
                  编辑
                </button>
              </td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="10" class="muted empty">暂无来料批次</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button></view
      ><view v-if="modal" class="modal-mask"
        ><view class="modal"
          ><view class="modal-title">{{ form.id ? '编辑来料批次' : '登记来料批次' }}</view
          ><view class="inspection-form-body"><view class="form-grid"
            ><view class="form-item"
              ><label>批次号 *</label><input v-model="form.lot_no" class="input" placeholder="LOT-20261127-001" /></view
            ><view class="form-item"><label>采购单号</label><input v-model="form.po_no" class="input" /></view
            ><view class="form-item"
              ><label>物料 *</label
              ><select v-model="form.material_id" class="select" @change="applyMaterialSupplier">
                <option value="">选择物料</option>
                <option v-for="option in materials" :key="option.id" :value="option.id">
                  {{ materialLabel(option) }}
                </option>
              </select></view
            ><view class="form-item"
              ><label>供应商 *</label
              ><select v-model="form.supplier_id" class="select">
                <option value="">选择供应商</option>
                <option v-for="option in suppliers" :key="option.id" :value="option.id">
                  {{ supplierLabel(option) }}
                </option>
              </select></view
            ><view class="form-item"
              ><label>来料数量 *</label
              ><input v-model="form.qty" class="input" type="digit" placeholder="0.0000" /></view
            ><view class="form-item"
              ><label>到货日期</label><input v-model="form.arrival_date" class="input" type="date" /></view
            ><view class="form-item"><label>仓库</label><input v-model="form.warehouse" class="input" /></view
            ><view class="form-item"><label>备注</label><input v-model="form.remark" class="input" /></view></view
          ></view><view class="modal-actions"
            ><button class="secondary" @click="modal = false">取消</button
            ><button class="primary" :disabled="saving" @click="save">{{ saving ? '保存中' : '保存' }}</button></view
          ></view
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
.lot-status {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  background: #eef4ff;
  color: #1769e0;
  font-size: 12px;
}
.lot-status.ok {
  background: #e9f8ef;
  color: #16864b;
}
.lot-status.bad {
  background: #fff0f0;
  color: #d33b3b;
}
.lot-status.doing {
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

.lots-workspace .toolbar .input {
  flex: 1 1 205px;
  max-width: 320px;
}
.lots-workspace .toolbar .select {
  flex: 0 0 auto;
}
.lots-workspace .inspection-list th:nth-child(6),
.lots-workspace .inspection-list td:nth-child(6) {
  white-space: nowrap;
}
.lots-workspace .inspection-list :is(th, td):last-child:not([colspan]) {
  min-width: 76px;
}
@media (max-width: 540px) {
  .lots-workspace .toolbar .input {
    flex-basis: 100%;
    max-width: none;
  }
  .lots-workspace .summary {
    margin-inline-start: 0;
  }
}
</style>

<style src="../../../styles/inspection.css"></style>
