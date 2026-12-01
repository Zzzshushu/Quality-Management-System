<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { fileApi } from '../../../api/system';
const list = ref([]),
  total = ref(0),
  page = ref(1),
  pageSize = ref(20),
  error = ref('');
const filters = reactive({ keyword: '', biz_type: '' });
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
async function load() {
  try {
    const r = await fileApi.list({ page: page.value, page_size: pageSize.value, ...filters });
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
function openFile(row) {
  error.value = '';
  fileApi
    .download(row.id)
    .then((buffer) => {
      const type = row.mime_type || 'application/octet-stream';
      const blob = new Blob([buffer], { type });
      const url = URL.createObjectURL(blob);
      if (typeof window === 'undefined') {
        uni.setClipboardData({ data: url });
        return;
      }
      const link = document.createElement('a');
      link.href = url;
      if (type.startsWith('image/') || type === 'application/pdf') {
        link.target = '_blank';
        link.rel = 'noopener';
      } else {
        link.download = row.file_name;
      }
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 30000);
    })
    .catch((e) => {
      error.value = e.message;
    });
}
onMounted(load);
</script>
<template>
  <AppShell
    ><view class="page-card"
      ><view class="toolbar"
        ><input v-model="filters.keyword" class="input" placeholder="文件名" /><input
          v-model="filters.biz_type"
          class="input"
          placeholder="业务类型"
        /><button class="secondary" @click="resetPageAndLoad()">查询</button
        ><view class="muted">共 {{ total }} 个附件</view></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>文件名</th>
              <th>业务类型</th>
              <th>大小</th>
              <th>类型</th>
              <th>上传人</th>
              <th>上传时间</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td>
                <strong>{{ row.file_name }}</strong><view class="muted">{{ row.file_path }}</view>
              </td>
              <td>{{ row.biz_type }}</td>
              <td>{{ (row.file_size / 1024).toFixed(1) }} KB</td>
              <td>{{ row.mime_type }}</td>
              <td>{{ row.real_name || row.username || '-' }}</td>
              <td class="muted">{{ row.created_at }}</td>
              <td><button class="small secondary" @click="openFile(row)">查看/下载</button></td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="7" class="muted">暂无附件</td>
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
.table-wrap {
  overflow-x: auto;
}
.table {
  min-width: 750px;
}
.table th:last-child,
.table td:last-child {
  white-space: nowrap;
}
.small {
  padding: 5px 9px;
  font-size: 12px;
}
.table td:first-child { min-width: 180px; max-width: 340px; white-space: normal; overflow-wrap: anywhere; }
.table :is(th, td):nth-child(3) { text-align: right; font-variant-numeric: tabular-nums; }
</style>
