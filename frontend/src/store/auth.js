import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { TOKEN_KEY } from '../config';
import { changePassword, getProfile, login as loginRequest, logout as logoutRequest } from '../api/auth';

export const useAuthStore = defineStore('auth', () => {
  const token = ref(uni.getStorageSync(TOKEN_KEY) || '');
  const user = ref(null);
  const permissions = ref([]);
  const menuTree = ref([]);

  const menuItems = computed(() => (menuTree.value || []).filter((item) => Number(item.perm_type) === 1));
  const displayName = computed(() => user.value?.real_name || user.value?.username || '未登录');

  function hasPermission(code) {
    if (!code) return true;
    return permissions.value.includes(code);
  }

  function setSession(data) {
    token.value = data.token;
    user.value = data.user;
    permissions.value = data.user?.permissions || [];
    menuTree.value = data.user?.menus || [];
    uni.setStorageSync(TOKEN_KEY, data.token);
  }

  async function loadProfile() {
    const profile = await getProfile();
    user.value = profile;
    permissions.value = profile.permissions || [];
    menuTree.value = profile.menus || [];
    return profile;
  }

  async function login(username, password) {
    const data = await loginRequest(username, password);
    setSession(data);
    return data;
  }

  async function refreshSession() {
    if (!token.value) return false;
    await loadProfile();
    return true;
  }

  async function changeCurrentPassword(oldPassword, newPassword) {
    await changePassword({ old_password: oldPassword, new_password: newPassword });
    clearSession();
  }

  async function logout() {
    try {
      if (token.value) await logoutRequest();
    } finally {
      clearSession();
    }
  }

  function clearSession() {
    token.value = '';
    user.value = null;
    permissions.value = [];
    menuTree.value = [];
    uni.removeStorageSync(TOKEN_KEY);
  }

  return {
    token,
    user,
    permissions,
    menuTree,
    menuItems,
    displayName,
    hasPermission,
    login,
    loadProfile,
    refreshSession,
    changeCurrentPassword,
    logout,
    clearSession
  };
});
