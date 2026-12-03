<script setup lang="ts">
/**
 * A wizard step's actions, kept at the bottom of the screen while the page scrolls (D-88). The default slot holds the
 * state next to them, such as the live audience or why the next step is not open yet; `actions` holds the buttons,
 * with the way on last.
 */
</script>

<template>
  <div class="step-bar">
    <div v-if="$slots.default" class="step-bar__info">
      <slot />
    </div>
    <div class="step-bar__actions">
      <slot name="actions" />
    </div>
  </div>
</template>

<style scoped>
.step-bar {
  position: sticky;
  bottom: 0;
  z-index: 10;
  display: flex;
  flex-wrap: wrap;
  gap: 12px 24px;
  align-items: center;
  justify-content: space-between;
  margin-top: 16px;
  padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color-lighter);
  border-radius: var(--el-card-border-radius);
  box-shadow:
    0 -2px 6px rgb(16 24 40 / 4%),
    0 -8px 24px rgb(16 24 40 / 8%);
}

.step-bar__info {
  flex: 1 1 240px;
  min-width: 0;
}

.step-bar__actions {
  margin-left: auto;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: flex-end;
}

.step-bar__actions :deep(.el-button + .el-button) {
  margin-left: 0;
}

@media (max-width: 767px) {
  .step-bar {
    flex-direction: column;
    align-items: stretch;
    padding: 10px 12px calc(10px + env(safe-area-inset-bottom));
  }

  .step-bar__actions {
    margin-left: 0;
  }

  .step-bar__info {
    flex-basis: auto;
  }

  .step-bar__actions :deep(.el-button) {
    flex: 1 1 0;
  }
}
</style>
