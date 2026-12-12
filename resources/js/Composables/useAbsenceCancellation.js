import { router } from '@inertiajs/vue3'
import { Trash2 } from '@lucide/vue'
import { ref } from 'vue'
import { useStaffConfirmation } from './useStaffConfirmation'

export function useAbsenceCancellation(copy) {
  const cancelling = ref(false)
  const confirmAction = useStaffConfirmation()

  async function cancelAbsence(id, { calendar, onSuccess, onError } = {}) {
    if (cancelling.value || !await confirmAction({
      title: copy.cancelAbsence,
      message: copy.confirmCancel,
      cancelLabel: copy.close,
      confirmLabel: copy.cancelAbsence,
      variant: 'danger',
      icon: Trash2,
    })) return

    router.delete('/staff/schedules/absences/' + id, {
      data: calendar ? { calendar } : {},
      preserveScroll: Boolean(calendar),
      onStart: () => { cancelling.value = true },
      onFinish: () => { cancelling.value = false },
      onSuccess,
      onError,
    })
  }

  return { cancelling, cancelAbsence }
}
