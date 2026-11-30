<template>
  <view class="qms-toolbar">
    <slot />
  </view>
</template>

<style scoped>
.qms-toolbar {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-wrap: wrap;
  margin-bottom: 12px;
}
</style>
