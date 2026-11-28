<script setup>
defineProps({
  title: { type: String, default: '' },
  visible: { type: Boolean, default: false },
  width: { type: String, default: 'min(720px, 96vw)' }
});
const emit = defineEmits(['close', 'submit']);
</script>

<template>
  <view v-if="visible" class="qms-modal-mask" @click.self="emit('close')">
    <view class="qms-modal" :style="{ width }">
      <view class="qms-modal-title">{{ title }}</view>
      <view class="qms-modal-body"><slot /></view>
      <view class="qms-modal-actions">
        <button class="secondary" @click="emit('close')">取消</button>
        <button class="primary" @click="emit('submit')">保存</button>
      </view>
    </view>
  </view>
</template>

<style scoped>
.qms-modal-mask {
  position: fixed;
  inset: 0;
  background: rgba(12, 20, 36, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 50;
  padding: 20px;
}
.qms-modal {
  max-height: 88vh;
  overflow: auto;
  background: #fff;
  border-radius: 14px;
  padding: 20px;
}
.qms-modal-title {
  font-size: 19px;
  font-weight: 700;
  margin-bottom: 18px;
}
.qms-modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}
</style>
