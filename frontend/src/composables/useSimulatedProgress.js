import { onBeforeUnmount, ref } from 'vue'

/**
 * Progreso simulado para UX móvil. No refleja el avance real del backend.
 */
export function useSimulatedProgress(options = {}) {
  const {
    estimatedMs = 30000,
    capPercent = 85,
    tickMs = 80,
    completeMs = 400,
  } = options

  const progress = ref(0)
  const label = ref('')
  const isRunning = ref(false)

  let tickTimer = null
  let labelTimer = null
  let startedAt = 0

  function clearTimers() {
    if (tickTimer) {
      clearInterval(tickTimer)
      tickTimer = null
    }
    if (labelTimer) {
      clearInterval(labelTimer)
      labelTimer = null
    }
  }

  function reset() {
    clearTimers()
    progress.value = 0
    label.value = ''
    isRunning.value = false
    startedAt = 0
  }

  function start(initialLabel = '') {
    clearTimers()
    progress.value = 0
    label.value = initialLabel
    isRunning.value = true
    startedAt = Date.now()

    tickTimer = setInterval(() => {
      const elapsed = Date.now() - startedAt
      const ratio = Math.min(1, elapsed / estimatedMs)
      const eased = 1 - (1 - ratio) ** 1.6
      const next = Math.min(capPercent, Math.round(eased * capPercent))

      if (elapsed > estimatedMs * 1.5) {
        const slowCap = Math.min(capPercent + 7, 92)
        progress.value = Math.min(slowCap, progress.value + 0.15)
      } else {
        progress.value = next
      }
    }, tickMs)
  }

  function rotateLabels(labels, intervalMs = 3500) {
    if (!Array.isArray(labels) || !labels.length) return
    let index = 0
    label.value = labels[0]
    labelTimer = setInterval(() => {
      index = (index + 1) % labels.length
      label.value = labels[index]
    }, intervalMs)
  }

  function complete() {
    clearTimers()
    return new Promise((resolve) => {
      const from = progress.value
      const startTime = Date.now()
      isRunning.value = true

      const animate = () => {
        const t = Math.min(1, (Date.now() - startTime) / completeMs)
        progress.value = Math.round(from + (100 - from) * t)
        if (t < 1) {
          requestAnimationFrame(animate)
        } else {
          progress.value = 100
          isRunning.value = false
          resolve()
        }
      }

      requestAnimationFrame(animate)
    })
  }

  async function fail() {
    await complete()
  }

  async function runWithSimulatedProgress(asyncFn, runOptions = {}) {
    const {
      labels = [],
      initialLabel = labels[0] ?? '',
    } = runOptions

    start(initialLabel)
    if (labels.length > 1) {
      rotateLabels(labels)
    }

    try {
      const result = await asyncFn()
      await complete()
      return result
    } catch (error) {
      await fail()
      throw error
    }
  }

  onBeforeUnmount(reset)

  return {
    progress,
    label,
    isRunning,
    start,
    rotateLabels,
    complete,
    fail,
    reset,
    runWithSimulatedProgress,
  }
}
