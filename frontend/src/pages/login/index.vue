<script setup>
import { ref } from 'vue';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const username = ref('admin');
const password = ref('');
const loading = ref(false);
const error = ref('');

async function submit() {
  if (!username.value || !password.value) {
    error.value = '请输入账号和密码';
    return;
  }
  loading.value = true;
  error.value = '';
  try {
    await auth.login(username.value.trim(), password.value);
    uni.reLaunch({ url: '/pages/workbench/index' });
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <view class="login-page">
    <view class="login-panel">
      <view class="logo">Q</view>
      <view class="title">品质管理系统</view>
      <view class="subtitle">Quality Management System</view>
      <view class="form">
        <label>登录账号</label>
        <input v-model="username" class="input" placeholder="请输入账号" />
        <label>登录密码</label>
        <input v-model="password" class="input" type="password" placeholder="请输入密码" @confirm="submit" />
        <view v-if="error" class="error">{{ error }}</view>
        <button class="primary login-button" :loading="loading" @click="submit">登录系统</button>
      </view>
      <view class="tip">统一鉴权 · RBAC 权限 · 操作审计</view>
    </view>
  </view>
</template>

<style scoped>
.login-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--qms-header-gradient);
  padding: 20px;
}
.login-panel {
  width: 400px;
  max-width: 96vw;
  border-radius: 20px;
  background: rgba(255, 255, 255, 0.98);
  padding: 36px;
  box-shadow: 0 24px 80px rgba(0, 0, 0, 0.28);
}
.logo {
  width: 54px;
  height: 54px;
  border-radius: 15px;
  background: var(--qms-primary);
  color: white;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 30px;
  font-weight: 800;
  margin-bottom: 18px;
}
.title {
  font-size: 26px;
  font-weight: 750;
  color: #172033;
}
.subtitle {
  color: var(--qms-text-secondary);
  font-size: 12px;
  letter-spacing: 1.1px;
  margin: 6px 0 30px;
}
.form label {
  display: block;
  font-size: 13px;
  color: #5f6b80;
  margin: 15px 0 7px;
}
.form .input {
  width: 100%;
  height: 44px;
  border: 1px solid #d8e0eb;
  border-radius: 9px;
  padding: 0 13px;
}
.login-button {
  width: 100%;
  margin-top: 22px;
  height: 44px;
}
.tip {
  margin-top: 24px;
  text-align: center;
  color: var(--qms-text-secondary);
  font-size: 12px;
}
.login-panel { padding: clamp(20px, 6vw, 36px); }
.form .error { padding: 9px 11px; border-radius: 7px; background: var(--qms-danger-soft); }
.login-button:focus-visible { outline: 2px solid var(--qms-heading); outline-offset: 3px; }
</style>
