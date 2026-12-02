/**
 * CR-206: status "sedang berpindah halaman" untuk garis progres — true selama guard + chunk halaman tujuan dimuat,
 * false saat selesai, gagal (galat/ditolak), atau dibatalkan; navigasi yang digantikan tidak mematikan navigasi baru.
 */
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { pasangNavigasiMuat } from '../useNavigasiMuat'

const stub = { render: () => null }

function tahanan() {
  let lepas!: () => void
  let gagal!: (e: Error) => void
  const janji = new Promise<{ default: typeof stub }>((r, j) => {
    lepas = () => r({ default: stub })
    gagal = j
  })
  return { pemuat: () => janji, lepas, gagal }
}

async function siapkan() {
  const lambat = tahanan()
  const lambat2 = tahanan()
  const rusak = tahanan()
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: stub },
      { path: '/lambat', component: lambat.pemuat },
      { path: '/lambat2', component: lambat2.pemuat },
      { path: '/rusak', component: rusak.pemuat },
      { path: '/tolak', component: stub, beforeEnter: () => false },
    ],
  })
  router.onError(() => {})
  await router.push('/')
  const { memuat, lepas } = pasangNavigasiMuat(router)
  return { router, memuat, lepas, lambat, lambat2, rusak }
}

describe('useNavigasiMuat (CR-206)', () => {
  it('true selama chunk tujuan dimuat, false sesudah berhasil', async () => {
    const { router, memuat, lambat } = await siapkan()
    const nav = router.push('/lambat')
    await flushPromises()
    expect(memuat.value).toBe(true)
    lambat.lepas()
    await nav
    expect(memuat.value).toBe(false)
  })

  it('gagal memuat chunk / ditolak guard → false', async () => {
    const { router, memuat, rusak } = await siapkan()
    const nav = router.push('/rusak').catch(() => {})
    await flushPromises()
    expect(memuat.value).toBe(true)
    rusak.gagal(new Error('chunk gagal'))
    await nav
    expect(memuat.value).toBe(false)

    await router.push('/tolak')
    expect(memuat.value).toBe(false)
  })

  it('navigasi lama digantikan navigasi baru → indikator tetap menyala sampai navigasi baru selesai', async () => {
    const { router, memuat, lambat, lambat2 } = await siapkan()
    const lama = router.push('/lambat')
    await flushPromises()
    const baru = router.push('/lambat2')
    await flushPromises()
    lambat.lepas()
    await lama
    expect(memuat.value).toBe(true)
    lambat2.lepas()
    await baru
    expect(memuat.value).toBe(false)
    expect(router.currentRoute.value.path).toBe('/lambat2')
  })

  it('R1 catatan 4: galat navigasi lama (chunk gagal) tidak mematikan indikator navigasi baru yang masih berjalan', async () => {
    const { router, memuat, rusak, lambat2 } = await siapkan()
    const lama = router.push('/rusak').catch(() => {})
    await flushPromises()
    const baru = router.push('/lambat2')
    await flushPromises()
    rusak.gagal(new Error('chunk lama gagal'))
    await lama
    await flushPromises()
    expect(memuat.value).toBe(true)
    lambat2.lepas()
    await baru
    expect(memuat.value).toBe(false)
  })

  it('lepas() mencabut hook router', async () => {
    const { router, memuat, lepas } = await siapkan()
    lepas()
    await router.push('/tolak')
    expect(memuat.value).toBe(false)
  })
})
