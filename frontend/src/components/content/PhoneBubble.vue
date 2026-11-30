<script setup lang="ts">
defineProps<{ text: string }>()
</script>

<template>
  <div class="bubble">{{ text }}</div>
</template>

<style scoped>
.bubble {
  display: inline-block;
  min-height: 20px;
  max-width: 100%;
  padding: 10px 14px;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
  background: var(--el-color-primary-light-9);
  border: 1px solid var(--el-color-primary-light-7);
  border-radius: 16px 16px 16px 4px;
}
</style>
