<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { standardApi } from '../../../api/std';
import { baseDataApi } from '../../../api/base';

const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const error = ref('');
const saving = ref(false);
const modal = ref(false);
const detailModal = ref(false);
const currentDetail = ref(null);
const filters = reactive({ keyword: '', std_type: '', status: '' });
const items = ref([]);
const plans = ref([]);
const materials = ref([]);
const products = ref([]);
const processes = ref([]);
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
const form = reactive(emptyForm());

function emptyForm() {
  return {
    id: null,
    std_no: '',
    std_name: '',
    std_type: 1,
    target_id: '',
    version: 'V1.0',
    effective_date: '',
    remark: '',
    items: []
  };
}

function newItem() {
  return {
    item_id: '',
    seq: form.items.length + 1,
    lsl: '',
    usl: '',
    target: '',
    unit: '',
    sample_plan_id: '',
    judge_type: 1
  };
}

async function loadList() {
  error.value = '';
  try {
    const result = await standardApi.standards({ page: page.value, page_size: pageSize.value, ...filters });
    list.value = result.list || [];
    total.value = result.total || 0;
  } catch (e) {
    error.value = e.message;
  }
}
const targetOptions = computed(() => {
  if (Number(form.std_type) === 2) return products.value;
  if (Number(form.std_type) === 3) return processes.value;
  return materials.value;
});

function typeText(type) {
  return { 1: 'Material', 2: 'Product', 3: 'Process' }[Number(type)] || '-';
}

function statusText(status) {
  return { 1: 'Draft', 2: 'Effective', 3: 'Obsolete' }[Number(status)] || '-';
}

async function loadOptions() {
  const [itemResult, planResult, materialResult, productResult, processResult] = await Promise.all([
    standardApi.inspectionItems({ page: 1, page_size: 100, status: 1 }),
    standardApi.samplingPlans({ page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('material', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('product', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('process', { page: 1, page_size: 100, status: 1 })
  ]);
  items.value = itemResult.list || [];
  plans.value = planResult.list || [];
  materials.value = materialResult.list || [];
  products.value = productResult.list || [];
  processes.value = processResult.list || [];
}

onMounted(async () => {
  await Promise.all([loadList(), loadOptions()]);
});
function resetForm() {
  Object.assign(form, emptyForm());
  form.items.push(newItem());
}

function openCreate() {
  error.value = '';
  resetForm();
  modal.value = true;
}

async function openEdit(row) {
  if (Number(row.status) !== 1) {
    error.value = 'Only draft SIP can be edited';
    return;
  }
  try {
    const data = await standardApi.detail(row.id);
    Object.assign(form, {
      id: data.id,
      std_no: data.std_no,
      std_name: data.std_name,
      std_type: Number(data.std_type),
      target_id: Number(data.target_id),
      version: data.version,
      effective_date: data.effective_date || '',
      remark: data.remark || '',
      items: (data.items || []).map((item) => ({
        item_id: Number(item.item_id),
        seq: Number(item.seq),
        lsl: item.lsl || '',
        usl: item.usl || '',
        target: item.target || '',
        unit: item.unit || '',
        sample_plan_id: Number(item.sample_plan_id || 0) || '',
        judge_type: Number(item.judge_type)
      }))
    });
    modal.value = true;
  } catch (e) {
    error.value = e.message;
  }
}
function nullableNumber(value) {
  return value === '' || value === null || value === undefined ? null : Number(value);
}

function addItem() {
  form.items.push(newItem());
}

function removeItem(index) {
  form.items.splice(index, 1);
}

async function save() {
  error.value = '';
  if (!form.std_no || !form.std_name || !form.target_id) {
    error.value = 'SIP number, name and target are required';
    return;
  }
  if (!form.items.length || form.items.some((item) => !item.item_id)) {
    error.value = 'At least one inspection item is required';
    return;
  }
  saving.value = true;
  try {
    await standardApi.save({
      ...form,
      std_type: Number(form.std_type),
      target_id: Number(form.target_id),
      items: form.items.map((item) => ({
        ...item,
        item_id: Number(item.item_id),
        sample_plan_id: nullableNumber(item.sample_plan_id),
        judge_type: Number(item.judge_type)
      }))
    });
    modal.value = false;
    await loadList();
  } catch (e) {
    error.value = e.message;
  } finally {
    saving.value = false;
  }
}
async function viewDetail(row) {
  try {
    currentDetail.value = await standardApi.detail(row.id);
    detailModal.value = true;
  } catch (e) {
    error.value = e.message;
  }
}

function publish(row, status) {
  const action = status === 2 ? 'publish' : 'obsolete';
  uni.showModal({
    title: 'Confirm',
    content: action + ' SIP ' + row.std_no + '?',
    success: async (result) => {
      if (!result.confirm) return;
      try {
        await standardApi.publish({
          id: row.id,
          status,
          effective_date: status === 2 ? new Date().toISOString().slice(0, 10) : undefined
        });
        await loadList();
      } catch (e) {
        error.value = e.message;
      }
    }
  });
}
function targetLabel(option) {
  if (Number(form.std_type) === 2) return option.product_code + ' ' + option.product_name;
  if (Number(form.std_type) === 3) return option.process_code + ' ' + option.process_name;
  return option.material_code + ' ' + option.material_name;
}

function itemLabel(option) {
  return option.item_code + ' ' + option.item_name;
}

function planLabel(option) {
  return option.plan_code + ' AQL ' + option.aql;
}
</script>
<template>
  <AppShell
    ><view class="page-card"
      ><view class="toolbar"
        ><input v-model="filters.keyword" class="input" placeholder="SIP no or name" /><select
          v-model="filters.std_type"
          class="select"
        >
          <option value="">All types</option>
          <option value="1">Material</option>
          <option value="2">Product</option>
          <option value="3">Process</option></select
        ><select v-model="filters.status" class="select">
          <option value="">All status</option>
          <option value="1">Draft</option>
          <option value="2">Effective</option>
          <option value="3">Obsolete</option></select
        ><button
          class="secondary"
          @click="
            page = 1;
            loadList();
          "
        >
          Search</button
        ><button v-perm="'std:sip:save'" class="primary" @click="openCreate">New SIP</button></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap"
        ><table class="table">
          <thead>
            <tr>
              <th>SIP No</th>
              <th>Name</th>
              <th>Type</th>
              <th>Target</th>
              <th>Version</th>
              <th>Status</th>
              <th>Owner</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td>{{ row.std_no }}</td>
              <td>{{ row.std_name }}</td>
              <td>{{ typeText(row.std_type) }}</td>
              <td>{{ row.target_name || '-' }}</td>
              <td>{{ row.version }}</td>
              <td>{{ statusText(row.status) }}</td>
              <td>{{ row.owner_name || '-' }}</td>
              <td>
                <view class="actions"
                  ><button class="small secondary" @click="viewDetail(row)">View</button
                  ><button v-if="Number(row.status) === 1" class="small secondary" @click="openEdit(row)">Edit</button
                  ><button
                    v-if="Number(row.status) === 1"
                    v-perm="'std:sip:publish'"
                    class="small primary"
                    @click="publish(row, 2)"
                  >
                    Publish</button
                  ><button
                    v-if="Number(row.status) === 2"
                    v-perm="'std:sip:publish'"
                    class="small danger"
                    @click="publish(row, 3)"
                  >
                    Obsolete
                  </button></view
                >
              </td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="8" class="muted">No data</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button
          class="secondary"
          :disabled="page <= 1"
          @click="
            page--;
            loadList();
          "
        >
          Prev</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button
          class="secondary"
          :disabled="page >= totalPages"
          @click="
            page++;
            loadList();
          "
        >
          Next
        </button></view
      ><view v-if="modal" class="modal-mask"
        ><view class="modal wide"
          ><view class="modal-title">{{ form.id ? 'Edit SIP' : 'New SIP' }}</view
          ><view class="form-grid"
            ><view class="form-item"><label>SIP No</label><input v-model="form.std_no" class="input" /></view
            ><view class="form-item"><label>Name</label><input v-model="form.std_name" class="input" /></view
            ><view class="form-item"
              ><label>Type</label
              ><select v-model="form.std_type" class="select">
                <option value="1">Material</option>
                <option value="2">Product</option>
                <option value="3">Process</option>
              </select></view
            ><view class="form-item"
              ><label>Target</label
              ><select v-model="form.target_id" class="select">
                <option value="">Select target</option>
                <option v-for="option in targetOptions" :key="option.id" :value="option.id">
                  {{ targetLabel(option) }}
                </option>
              </select></view
            ><view class="form-item"><label>Version</label><input v-model="form.version" class="input" /></view
            ><view class="form-item"
              ><label>Effective Date</label><input v-model="form.effective_date" class="input" type="date" /></view
            ><view class="form-item full"
              ><label>Remark</label><input v-model="form.remark" class="input" /></view></view
          ><view class="section-head"
            ><view class="section-title">Inspection Items</view
            ><button class="small secondary" @click="addItem">Add Item</button></view
          ><view class="table-wrap"
            ><table class="table item-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Item</th>
                  <th>Plan</th>
                  <th>LSL</th>
                  <th>USL</th>
                  <th>Target</th>
                  <th>Unit</th>
                  <th>Judge</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(item, index) in form.items" :key="index">
                  <td>{{ index + 1 }}</td>
                  <td>
                    <select v-model="item.item_id" class="input mini">
                      <option value="">Select</option>
                      <option v-for="option in items" :key="option.id" :value="option.id">
                        {{ itemLabel(option) }}
                      </option>
                    </select>
                  </td>
                  <td>
                    <select v-model="item.sample_plan_id" class="input mini">
                      <option value="">None</option>
                      <option v-for="option in plans" :key="option.id" :value="option.id">
                        {{ planLabel(option) }}
                      </option>
                    </select>
                  </td>
                  <td><input v-model="item.lsl" class="input mini" /></td>
                  <td><input v-model="item.usl" class="input mini" /></td>
                  <td><input v-model="item.target" class="input mini" /></td>
                  <td><input v-model="item.unit" class="input micro" /></td>
                  <td>
                    <select v-model="item.judge_type" class="input micro">
                      <option value="1">Variable</option>
                      <option value="2">Attribute</option>
                    </select>
                  </td>
                  <td><button class="small danger" @click="removeItem(index)">Del</button></td>
                </tr>
              </tbody>
            </table></view
          ><view class="modal-actions"
            ><button class="secondary" @click="modal = false">Cancel</button
            ><button class="primary" :disabled="saving" @click="save">
              {{ saving ? 'Saving' : 'Save Draft' }}
            </button></view
          ></view
        ></view
      ><view v-if="detailModal && currentDetail" class="modal-mask"
        ><view class="modal wide"
          ><view class="modal-title">{{ currentDetail.std_no }} / {{ currentDetail.version }}</view
          ><view class="detail-meta"
            ><view><span class="muted">Name</span> {{ currentDetail.std_name }}</view
            ><view><span class="muted">Type</span> {{ typeText(currentDetail.std_type) }}</view
            ><view><span class="muted">Target</span> {{ currentDetail.target_name }}</view
            ><view><span class="muted">Status</span> {{ statusText(currentDetail.status) }}</view></view
          ><view class="table-wrap"
            ><table class="table">
              <thead>
                <tr>
                  <th>Item</th>
                  <th>Plan</th>
                  <th>LSL</th>
                  <th>USL</th>
                  <th>Target</th>
                  <th>Judge</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in currentDetail.items" :key="item.id">
                  <td>{{ item.item_code }} {{ item.item_name }}</td>
                  <td>{{ item.sample_plan_code || '-' }}</td>
                  <td>{{ item.lsl || '-' }}</td>
                  <td>{{ item.usl || '-' }}</td>
                  <td>{{ item.target || '-' }}</td>
                  <td>{{ Number(item.judge_type) === 1 ? 'Variable' : 'Attribute' }}</td>
                </tr>
              </tbody>
            </table></view
          ><view class="modal-actions"
            ><button class="secondary" @click="detailModal = false">Close</button></view
          ></view
        ></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.wide {
  width: min(1180px, 96vw);
}
.full {
  grid-column: 1 / -1;
}
.section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin: 20px 0 10px;
}
.section-title {
  font-size: 16px;
  font-weight: 700;
}
.item-table {
  min-width: 940px;
}
.mini {
  min-width: 120px;
  width: 140px;
}
.micro {
  min-width: 80px;
  width: 90px;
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
.detail-meta {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}
@media (max-width: 760px) {
  .detail-meta {
    grid-template-columns: 1fr 1fr;
  }
}
</style>
