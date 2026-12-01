<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { logApi } from '../../../api/system';
const list = ref([]),
  total = ref(0),
  page = ref(1),
  pageSize = ref(20),
  error = ref('');
const filters = reactive({ module: '', action: '', method: '', date_from: '', date_to: '' });
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
async function load() {
  try {
    const r = await logApi.list({ page: page.value, page_size: pageSize.value, ...filters });
    list.value = r.list || [];
    total.value = r.total || 0;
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
  <AppShell
    ><view class="page-card"
      ><view class="toolbar"
        ><input v-model="filters.module" class="input" placeholder="模块" /><input
          v-model="filters.action"
          class="input"
          placeholder="动作"
        /><input v-model="filters.method" class="input short" placeholder="方法" /><input
          v-model="filters.date_from"
          class="input"
          type="date"
        /><input v-model="filters.date_to" class="input" type="date" /><button
          class="secondary"
          @click="resetPageAndLoad()"
        >
          查询</button
        ><view class="muted">共 {{ total }} 条</view></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>时间</th>
              <th>用户</th>
              <th>模块</th>
              <th>动作</th>
              <th>方法</th>
              <th>路径</th>
              <th>业务码</th>
              <th>耗时</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td class="muted">{{ row.created_at }}</td>
              <td>{{ row.real_name || row.username || '-' }}</td>
              <td>{{ row.module }}</td>
              <td>{{ row.action }}</td>
              <td>{{ row.method }}</td>
              <td class="url">{{ row.url }}</td>
              <td>
                <span :class="['tag', row.result_code === 0 ? 'ok' : 'off']">{{ row.result_code }}</span>
              </td>
              <td>{{ row.cost_ms }} ms</td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="8" class="muted">暂无日志</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.short {
  min-width: 90px;
}
.url {
  max-width: 360px;
  overflow-wrap: anywhere;
}
.ok {
  color: #168451;
  background: #e8f7ef;
}
.off {
  color: #a52f2f;
  background: #fff0f0;
}
.table td:nth-child(7) { min-width: 175px; max-width: 320px; white-space: normal; overflow-wrap: anywhere; font-family: ui-monospace, monospace; }
.table :is(th, td):nth-child(9) { text-align: right; font-variant-numeric: tabular-nums; }
</style>
