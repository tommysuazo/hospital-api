import { router } from '@inertiajs/vue3'
import { inject, onBeforeUnmount, provide, ref } from 'vue'

const previousPageKey = Symbol('staffPreviousPage')
const historyKey = 'staffPreviousPage'

function staffPath({ pathname, search, hash }) {
  return pathname === '/staff' || pathname.startsWith('/staff/') ? pathname + search + hash : null
}

function browserPreviousPage() {
  const navigation = window.navigation
  const entry = navigation?.entries()[navigation.currentEntry?.index - 1]
  if (!entry?.url) return null

  const url = new URL(entry.url)
  return url.origin === window.location.origin ? staffPath(url) : null
}

export function provideStaffNavigation() {
  const previousPage = ref(null)
  const origins = new WeakMap()

  const stopBeforeUpdate = router.on('beforeUpdate', ({ detail: { page } }) => {
    origins.set(page, staffPath(window.location))
  })

  const stopNavigate = router.on('navigate', ({ detail: { page } }) => {
    const remembered = page.rememberedState?.[historyKey]
    if (remembered?.destination === page.url) {
      previousPage.value = remembered.origin
      return
    }

    const origin = origins.get(page) ?? browserPreviousPage()
    previousPage.value = origin === page.url ? null : origin
    if (previousPage.value) {
      router.remember({ destination: page.url, origin: previousPage.value }, historyKey)
    }
  })

  provide(previousPageKey, previousPage)
  onBeforeUnmount(() => {
    stopBeforeUpdate()
    stopNavigate()
  })
}

export function useStaffPreviousPage() {
  return inject(previousPageKey)
}
