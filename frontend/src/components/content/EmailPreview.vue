<script setup lang="ts">
defineProps<{ html: string }>()
</script>

<template>
  <iframe class="email-preview" sandbox="" :srcdoc="html" title="Email" />
</template>

<style scoped>
.email-preview {
  /* The border stays inside the width, so the frame never makes its card scroll sideways. */
  box-sizing: border-box;
  display: block;
  width: 100%;
  height: 460px;
  background: #fff;
  border: 1px solid var(--el-border-color-light);
  border-radius: var(--el-border-radius-base);
}
</style>
