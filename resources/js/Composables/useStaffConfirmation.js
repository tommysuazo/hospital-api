import { inject, onBeforeUnmount, provide, shallowRef } from 'vue'

const confirmationKey = Symbol('staffConfirmation')

export function provideStaffConfirmation() {
  const confirmation = shallowRef(null)
  let resolveConfirmation = null

  function finishConfirmation(confirmed) {
    const resolve = resolveConfirmation
    resolveConfirmation = null
    confirmation.value = null
    resolve?.(confirmed)
  }

  function confirmAction(options) {
    if (resolveConfirmation) return Promise.resolve(false)

    return new Promise(resolve => {
      resolveConfirmation = resolve
      confirmation.value = options
    })
  }

  provide(confirmationKey, confirmAction)
  onBeforeUnmount(() => finishConfirmation(false))

  return { confirmation, finishConfirmation }
}

export function useStaffConfirmation() {
  return inject(confirmationKey)
}
