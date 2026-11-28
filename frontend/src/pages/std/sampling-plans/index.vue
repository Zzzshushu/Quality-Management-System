<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { standardApi } from '../../../api/std';

const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const error = ref('');
const filters = reactive({ keyword: '', status: '' });
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));

async function load() {
  error.value = '';
  try {
    const result = await standardApi.samplingPlans({ page: page.value, page_size: pageSize.value, ...filters });
    list.value = result.list || [];
    total.value = result.total || 0;
  } catch (e) {
    error.value = e.message;
  }
}

function resetPageAndLoad() {
  page.value = 1;
  return load();
}

onMounted(load);
</script>
<template>
  <AppShell>
    <view class="page-card">
      <view class="toolbar">
        <input v-model="filters.keyword" class="input" placeholder="Plan code or name" />
        <select v-model="filters.status" class="select">
          <option value="">All</option>
          <option value="1">Active</option>
          <option value="0">Inactive</option>
        </select>
        <button class="secondary" @click="resetPageAndLoad()">Search</button>
        <view class="muted">Total {{ total }}</view>
      </view>
      <view v-if="error" class="error">{{ error }}</view>
      <view class="table-wrap"
        ><table class="table">
          <thead>
            <tr>
              <th>Code</th>
              <th>Name</th>
              <th>AQL</th>
              <th>Lot Min</th>
              <th>Lot Max</th>
              <th>Sample</th>
              <th>Ac</th>
              <th>Re</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td>{{ row.plan_code }}</td>
              <td>{{ row.plan_name }}</td>
              <td>{{ row.aql }}</td>
              <td>{{ row.lot_min }}</td>
              <td>{{ row.lot_max }}</td>
              <td>{{ row.sample_size }}</td>
              <td>{{ row.ac }}</td>
              <td>{{ row.re }}</td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="8" class="muted">No data</td>
            </tr>
          </tbody>
        </table></view
      >
      <view class="pager">
        <button class="secondary" :disabled="page <= 1" @click="resetPageAndLoad()">Prev</button>
        <text>{{ page }} / {{ totalPages }}</text>
        <button class="secondary" :disabled="page >= totalPages" @click="resetPageAndLoad()">Next</button>
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.table td {
  white-space: nowrap;
}
</style>
