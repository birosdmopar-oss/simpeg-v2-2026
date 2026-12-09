import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'

import { Role } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { normalisasiStudi, tbService } from '../services/studi.service'
import StudiDetailPage from '../views/StudiDetailPage.vue'

vi.mock('../services/studi.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../services/studi.service')>()
  return { ...actual, tbService: { ...actual.tbService, detail: vi.fn(), opsi: vi.fn() } }
})

enableAutoUnmount(afterEach)

it.each([
  { pengguna: 'Super Admin', role: Role.SUPER_ADMIN, menuTampil: true },
  { pengguna: 'Pegawai', role: Role.PEGAWAI, menuTampil: false },
])('$pengguna melihat baris perpanjangan dengan menu tampil = $menuTampil', async ({ role, menuTampil }) => {
  vi.mocked(tbService.detail).mockResolvedValue({
    ...normalisasiStudi({ id_riwayat_tb: 1 }, 'tb'),
    status_penuh: null,
    lampiran: [],
    surat: [],
    perpanjangan: [{ id: 7, tgl_mulai_perpan: '2029-01-01', tgl_akhir_perpan: '2029-06-30', lampiran: [] }],
  })
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/tb', name: 'layanan-tb', component: { render: () => null } })
  router.addRoute({ path: '/layanan/tb/:id', component: StudiDetailPage })
  await router.push('/layanan/tb/1')
  const wrapper = mount(StudiDetailPage, { props: { jenis: 'tb' }, global: { plugins: [router] } })
  await flushPromises()

  const baris = wrapper.get('[data-testid="tb-perpan-7"]')
  // CR-251 R2 (wording legacy form_extend.php:280-282): periode dipisah ke kolom Tgl. Mulai dan Tgl. Akhir.
  expect(baris.get('[data-kolom="tgl-mulai"]').text()).toBe('01/01/2029')
  expect(baris.get('[data-kolom="tgl-akhir"]').text()).toBe('30/06/2029')
  expect(baris.find('[data-testid="tb-perpan-actions-7"]').exists()).toBe(menuTampil)
})
