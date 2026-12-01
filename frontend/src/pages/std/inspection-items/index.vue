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

function statusText(status) {
  return Number(status) === 1 ? '启用' : '停用';
}

async function load() {
  error.value = '';
  try {
    const result = await standardApi.inspectionItems({ page: page.value, page_size: pageSize.value, ...filters });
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
  <AppShell class="item-catalog quality-detail">
    <view class="page-card">
      <view class="catalog-heading">检验项目清单</view>
      <view class="toolbar">
        <input v-model="filters.keyword" class="input" placeholder="项目编码或名称" />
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
              <th>项目编码</th>
              <th>项目名称</th>
              <th>类别</th>
              <th>单位</th>
              <th>检验方法</th>
              <th>状态</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td>{{ row.item_code }}</td>
              <td>{{ row.item_name }}</td>
              <td>{{ row.category || '-' }}</td>
              <td>{{ row.unit || '-' }}</td>
              <td>{{ row.method || '-' }}</td>
              <td><span class="catalog-status" :data-status="row.status">{{ statusText(row.status) }}</span></td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="6" class="muted">暂无数据</td>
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
.item-catalog .table td:nth-child(5) { min-width: 150px; max-width: 360px; white-space: normal; overflow-wrap: anywhere; }
</style>
