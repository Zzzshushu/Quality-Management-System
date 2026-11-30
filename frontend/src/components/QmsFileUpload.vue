<script setup>
import { uploadFile } from '../utils/request';

const props = defineProps({
  action: { type: String, default: '/api/file/upload' },
  formData: { type: Object, default: () => ({}) },
  label: { type: String, default: '选择文件' }
});
const emit = defineEmits(['success', 'error']);

async function choose() {
  try {
    const picked = await new Promise((resolve, reject) => {
      uni.chooseFile({
        count: 1,
        success: resolve,
        fail: reject
      });
    });
    const filePath = picked.tempFiles?.[0]?.path || picked.tempFilePaths?.[0];
    if (!filePath) return;
    const result = await uploadFile(props.action, filePath, props.formData, { loading: true, loadingText: '上传中' });
    emit('success', result);
  } catch (error) {
    emit('error', error);
  }
}
</script>

<template>
  <button class="secondary" @click="choose">{{ label }}</button>
</template>
