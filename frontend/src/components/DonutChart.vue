<script lang="ts">
/** One slice of the ring; slices with no value are left out. `color` is any CSS color, CSS variables too. */
export interface DonutSegment {
  key: string
  value: number
  color: string
}
</script>

<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    segments: DonutSegment[]
    /** Read out instead of the drawing, which is hidden from screen readers. */
    label: string
    size?: number
    thickness?: number
  }>(),
  { size: 112, thickness: 12 },
)

// A plain SVG ring: no chart library for a few slices.
const radius = computed(() => (props.size - props.thickness) / 2)
const circumference = computed(() => 2 * Math.PI * radius.value)
const total = computed(() => props.segments.reduce((sum, segment) => sum + segment.value, 0))

/** Each slice as a dash on the ring, starting at 12 o'clock and going clockwise. */
const arcs = computed(() => {
  let offset = 0

  return props.segments
    .filter((segment) => segment.value > 0)
    .map((segment) => {
      const length = (segment.value / total.value) * circumference.value
      const arc = {
        key: segment.key,
        color: segment.color,
        dasharray: `${length} ${circumference.value - length}`,
        dashoffset: -offset,
      }
      offset += length
      return arc
    })
})
</script>

<template>
  <div
    class="donut"
    :style="{ width: `${size}px`, height: `${size}px` }"
    role="img"
    :aria-label="label"
  >
    <svg :width="size" :height="size" :viewBox="`0 0 ${size} ${size}`" aria-hidden="true">
      <g :transform="`rotate(-90 ${size / 2} ${size / 2})`">
        <circle
          :cx="size / 2"
          :cy="size / 2"
          :r="radius"
          fill="none"
          class="donut__track"
          :stroke-width="thickness"
        />
        <circle
          v-for="arc in arcs"
          :key="arc.key"
          :cx="size / 2"
          :cy="size / 2"
          :r="radius"
          fill="none"
          :style="{ stroke: arc.color }"
          :stroke-width="thickness"
          :stroke-dasharray="arc.dasharray"
          :stroke-dashoffset="arc.dashoffset"
          class="donut__arc"
        />
      </g>
    </svg>
    <div class="donut__center" aria-hidden="true"><slot /></div>
  </div>
</template>

<style scoped>
.donut {
  position: relative;
  flex-shrink: 0;
}

.donut svg {
  display: block;
}

.donut__track {
  stroke: var(--el-fill-color);
}

.donut__arc {
  transition:
    stroke-dasharray 0.4s ease,
    stroke-dashoffset 0.4s ease;
}

.donut__center {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  line-height: 1.15;
  text-align: center;
}

@media (prefers-reduced-motion: reduce) {
  .donut__arc {
    transition: none;
  }
}
</style>
