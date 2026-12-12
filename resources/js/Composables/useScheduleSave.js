import { onBeforeUnmount, ref, shallowRef } from 'vue'

export function useScheduleSave(form, message, { requireConfirmation = false } = {}) {
  const checking = ref(false)
  const open = ref(false)
  const impact = shallowRef(null)
  let request
  let proceed

  async function review(url, method, payload, onSuccess) {
    if (checking.value || form.processing) return
    checking.value = true
    form.clearErrors()
    request = new AbortController()
    const { signal } = request

    try {
      const token = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='))
      const response = await fetch(url + '/preview', {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token ? decodeURIComponent(token.slice(11)) : '' },
        body: JSON.stringify(payload),
        signal,
      })
      const result = await response.json()
      if (signal.aborted) return
      if (!response.ok) {
        if (result.errors) form.setError(Object.fromEntries(Object.entries(result.errors).map(([key, messages]) => [key, messages[0]])))
        else form.setError('schedule', result.message || message)
        return
      }
      proceed = () => form.transform(() => ({ ...payload, confirmation: result.confirmation })).submit(method, url, {
        preserveScroll: true,
        onSuccess,
      })
      if (requireConfirmation || result.appointments.length) {
        impact.value = result.appointments
        open.value = true
      } else {
        proceed()
      }
    } catch {
      if (!signal.aborted) form.setError('schedule', message)
    } finally {
      checking.value = false
    }
  }

  function confirm() {
    if (!open.value || form.processing) return
    open.value = false
    proceed?.()
  }

  onBeforeUnmount(() => request?.abort())

  return { checking, open, impact, review, confirm }
}
