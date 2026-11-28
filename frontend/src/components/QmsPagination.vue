<script setup>
import { computed } from 'vue';

const props = defineProps({
  page: { type: Number, default: 1 },
  pageSize: { type: Number, default: 20 },
  total: { type: Number, default: 0 }
});
const emit = defineEmits(['update:page', 'change']);

const totalPages = computed(() => Math.max(1, Math.ceil(props.total / props.pageSize)));

function go(page) {
  const next = Math.min(totalPages.value, Math.max(1, page));
  emit('update:page', next);
  emit('change', next);
}
</script>

<template>
  <view class="qms-pagination">
    <button class="secondary" :disabled="page <= 1" @click="go(page - 1)">上一页</button>
    <text>{{ page }} / {{ totalPages }}</text>
    <button class="secondary" :disabled="page >= totalPages" @click="go(page + 1)">下一页</button>
  </view>
</template>

<style scoped>
.qms-pagination {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  gap: 12px;
  margin-top: 14px;
}
</style>
