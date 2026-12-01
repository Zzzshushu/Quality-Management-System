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

onMounted(load);
</script>
<template>
  <AppShell class="sampling-catalog quality-detail">
    <view class="page-card">
      <view class="catalog-heading">抽样方案清单</view>
      <view class="toolbar">
        <input v-model="filters.keyword" class="input" placeholder="方案编码或名称" />
        <select v-model="filters.status" class="select">
          <option value="">全部状态</option>
          <option value="1">启用</option>
          <option value="0">停用</option>
        </select>
        <button class="secondary" @click="resetPageAndLoad()">查询</button>
        <view class="muted">共 {{ total }} 条</view>
      </view>
      <view v-if="error" class="error">{{ error }}</view>
      <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>方案编码</th>
              <th>方案名称</th>
              <th>接收质量限(AQL)</th>
              <th>批量下限</th>
              <th>批量上限</th>
              <th>抽样数</th>
              <th>接收数(Ac)</th>
              <th>拒收数(Re)</th>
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
              <td colspan="8" class="muted">暂无数据</td>
            </tr>
          </tbody>
        </table></view
      >
      <view class="pager">
        <button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button>
        <text>{{ page }} / {{ totalPages }}</text>
        <button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button>
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.table td {
  white-space: nowrap;
}
.sampling-catalog .table :is(th, td):nth-child(n + 3) { text-align: right; font-variant-numeric: tabular-nums; }
.sampling-catalog .table td:nth-child(n + 6) { font-weight: 650; }
</style>
