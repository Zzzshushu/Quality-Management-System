<script setup>
defineProps({
  columns: { type: Array, required: true },
  rows: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  emptyText: { type: String, default: '暂无数据' }
});
</script>

<template>
  <view class="qms-table-wrap">
    <table class="qms-table">
      <thead>
        <tr>
          <th v-for="column in columns" :key="column.key">{{ column.title }}</th>
        </tr>
      </thead>
      <tbody>
        <slot name="body" :rows="rows" />
        <tr v-if="!loading && !rows.length">
          <td :colspan="columns.length" class="muted">{{ emptyText }}</td>
        </tr>
        <tr v-if="loading">
          <td :colspan="columns.length" class="muted">加载中...</td>
        </tr>
      </tbody>
    </table>
  </view>
</template>

<style scoped>
.qms-table-wrap {
  width: 100%;
  overflow-x: auto;
}
.qms-table {
  width: 100%;
  border-collapse: collapse;
}
.qms-table th,
.qms-table td {
  border-bottom: 1px solid #edf0f5;
  padding: 10px 8px;
  text-align: left;
  vertical-align: top;
}
.qms-table th {
  background: #f8fafc;
  color: #65718a;
  font-weight: 600;
}
</style>
