<script setup>
// Catatan Progres (Modul 8, TRN-08 / MGT-44). Satu halaman untuk dua peran:
// trainer menulis dan mengubah catatannya sendiri, Management hanya membaca. Aturan sebenarnya ditegakkan backend.
import { computed, onMounted, ref, watch } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'
import { toast } from '@/lib/feedback'
import { formatDateShort, unwrap } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const canWrite = computed(() => auth.isTrainer && !auth.isManagement)
const canCuratePortfolio = computed(() => auth.can('manage programs') || auth.can('review reports'))

const inputCls = 'w-full rounded-lg border border-outline-variant bg-white px-space-sm py-2.5 font-body-md text-body-md text-on-surface'

const QUICK_TAGS = ref([
  'Fokus sangat baik selama sesi.',
  'Aktif bertanya dan antusias berdiskusi.',
  'Berhasil menyelesaikan latihan mandiri.',
  'Kerja sama tim sangat baik.',
  'Perlu latihan tambahan di rumah.',
])
api.get('/operational-settings').then((res) => {
  const tags = res.data?.data?.trainer_quick_tags
  if (Array.isArray(tags) && tags.length) QUICK_TAGS.value = tags
}).catch(() => {})

const classes = ref([])
const roster = ref([])
const sessions = ref([])
const notes = ref([])
const classId = ref('')
const studentId = ref('')
const loading = ref(false)
const loadError = ref('')
const notice = ref('')

// Form catatan baru
const form = ref({ class_session_id: '', student_id: '', note: '', project_title: '', project_url: '', portfolio_category: 'game', is_featured_portfolio: false, attachment: null })
const saving = ref(false)
const formError = ref('')

// Ubah catatan sendiri
const editingId = ref(null)
const editText = ref('')

async function loadClasses() {
  try {
    const { data } = await api.get('/class-groups', { params: { per_page: 100, is_active: 1 } })
    classes.value = unwrap(data)
  } catch (err) {
    loadError.value = apiErrorMessage(err, 'Gagal memuat daftar kelas.')
  }
}

async function loadClassDetail() {
  roster.value = []
  sessions.value = []
  studentId.value = ''
  form.value = { class_session_id: '', student_id: '', note: '' }
  if (!classId.value) return
  try {
    const [r, s] = await Promise.all([
      api.get(`/class-groups/${classId.value}/enrollments`),
      api.get('/class-sessions', { params: { class_group_id: classId.value, per_page: 100 } }),
    ])
    roster.value = unwrap(r.data)
    // Sesi terbaru lebih dulu: trainer biasanya mencatat pertemuan yang baru selesai.
    sessions.value = unwrap(s.data).slice().reverse()
  } catch (err) {
    loadError.value = apiErrorMessage(err, 'Gagal memuat siswa dan sesi kelas.')
  }
}

async function loadNotes() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get('/progress-notes', {
      params: {
        class_group_id: classId.value || undefined,
        student_id: studentId.value || undefined,
        per_page: 50,
      },
    })
    notes.value = unwrap(data)
  } catch (err) {
    loadError.value = apiErrorMessage(err, 'Gagal memuat catatan progres.')
  } finally {
    loading.value = false
  }
}

async function submit() {
  saving.value = true
  formError.value = ''
  notice.value = ''
  try {
    const hasExtra = !!(form.value.project_title?.trim() || form.value.project_url?.trim() || form.value.attachment)
    if (hasExtra) {
      const fd = new FormData()
      fd.append('class_session_id', String(form.value.class_session_id))
      fd.append('student_id', String(form.value.student_id))
      fd.append('note', form.value.note)
      if (form.value.project_title?.trim()) fd.append('project_title', form.value.project_title.trim())
      if (form.value.project_url?.trim()) fd.append('project_url', form.value.project_url.trim())
      if (form.value.portfolio_category) fd.append('portfolio_category', form.value.portfolio_category)
      fd.append('is_featured_portfolio', form.value.is_featured_portfolio ? '1' : '0')
      if (form.value.attachment) fd.append('attachment', form.value.attachment)
      await api.post('/progress-notes', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    } else {
      await api.post('/progress-notes', { class_session_id: form.value.class_session_id, student_id: form.value.student_id, note: form.value.note })
    }
    Object.assign(form.value, { note: '', project_title: '', project_url: '', is_featured_portfolio: false, attachment: null })
    notice.value = 'Catatan tersimpan.'
    toast.success('Catatan progres & karya tersimpan.')
    await loadNotes()
  } catch (err) {
    formError.value = apiErrorMessage(err, 'Gagal menyimpan catatan.')
  } finally {
    saving.value = false
  }
}

function startEdit(n) {
  editingId.value = n.id
  editText.value = n.note
  formError.value = ''
}

function appendQuickTag(tag) {
  const current = form.value.note.trim()
  if (current.includes(tag)) return
  form.value.note = current ? current + ' ' + tag : tag
}

async function saveEdit(n) {
  formError.value = ''
  try {
    await api.put(`/progress-notes/${n.id}`, { note: editText.value })
    editingId.value = null
    await loadNotes()
  } catch (err) {
    formError.value = apiErrorMessage(err, 'Gagal mengubah catatan.')
  }
}

async function toggleFeature(n) {
  try {
    await api.patch('/progress-notes/' + n.id + '/feature', { is_featured_portfolio: !n.is_featured_portfolio, portfolio_category: n.portfolio_category || 'game', project_title: n.project_title })
    toast.success(!n.is_featured_portfolio ? 'Karya ditampilkan di Galeri Publik /karya.' : 'Karya disembunyikan dari galeri publik.')
    await loadNotes()
  } catch (err) {
    toast.error(apiErrorMessage(err, 'Gagal memperbarui status galeri karya.'))
  }
}

const sessionLabel = (s) => `${formatDateShort(s.date)} · Pertemuan ${s.meeting_no}`
const isMine = (n) => n.trainer?.id === auth.user?.id

watch(classId, async () => {
  await loadClassDetail()
  await loadNotes()
})
watch(studentId, () => {
  form.value.student_id = studentId.value
  loadNotes()
})

onMounted(async () => {
  await loadClasses()
  await loadNotes()
})
</script>

<template>
  <div class="space-y-space-md">
    <div>
      <h1 class="font-headline-md text-headline-md text-on-surface">Catatan Progres</h1>
      <p class="font-body-md text-body-md text-on-surface-variant">
        {{ canWrite ? 'Catat perkembangan siswa pada tiap sesi kelas Anda.' : 'Catatan progres siswa dari trainer di cabang Anda.' }}
      </p>
    </div>

    <p v-if="loadError" class="rounded-lg bg-error-container px-space-sm py-2 text-on-error-container">{{ loadError }}</p>

    <div class="grid gap-space-sm sm:grid-cols-2">
      <label class="block">
        <span class="font-label-md text-label-md text-on-surface-variant">Kelas</span>
        <select v-model="classId" :class="inputCls">
          <option value="">Semua kelas</option>
          <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </label>
      <label class="block">
        <span class="font-label-md text-label-md text-on-surface-variant">Siswa</span>
        <select v-model="studentId" :class="inputCls" :disabled="!classId">
          <option value="">Semua siswa</option>
          <option v-for="e in roster" :key="e.id" :value="e.student.id">{{ e.student.name }}</option>
        </select>
      </label>
    </div>

    <form v-if="canWrite && classId" class="space-y-space-sm rounded-xl border border-outline-variant bg-white p-space-md" @submit.prevent="submit">
      <h2 class="font-title-md text-title-md text-on-surface">Tambah catatan</h2>
      <label class="block">
        <span class="font-label-md text-label-md text-on-surface-variant">Sesi</span>
        <select v-model="form.class_session_id" required :class="inputCls">
          <option value="" disabled>Pilih sesi</option>
          <option v-for="s in sessions" :key="s.id" :value="s.id">{{ sessionLabel(s) }}</option>
        </select>
      </label>
      <label class="block">
        <span class="font-label-md text-label-md text-on-surface-variant">Siswa</span>
        <select v-model="form.student_id" required :class="inputCls">
          <option value="" disabled>Pilih siswa</option>
          <option v-for="e in roster" :key="e.id" :value="e.student.id">{{ e.student.name }}</option>
        </select>
      </label>
      <div class="flex flex-col gap-1.5">
        <span class="font-label-sm text-label-sm font-semibold text-on-surface-variant">Tag observasi cepat (ketuk untuk menambah)</span>
        <div class="flex flex-wrap gap-1.5">
          <button
            v-for="tag in QUICK_TAGS"
            :key="tag"
            type="button"
            class="min-h-[36px] rounded-full border border-primary/25 bg-primary-fixed/40 px-3 py-1 font-label-sm text-label-sm font-medium text-primary hover:bg-primary-fixed"
            @click="appendQuickTag(tag)"
          >
            + {{ tag }}
          </button>
        </div>
      </div>
      <label class="block">
        <span class="font-label-md text-label-md text-on-surface-variant">Catatan</span>
        <textarea v-model="form.note" required rows="3" maxlength="2000" :class="inputCls" />
      </label>
      <details class="rounded-lg border border-outline-variant/70 bg-surface-container-low/50 p-3">
        <summary class="cursor-pointer font-label-md font-bold text-primary">+ Lampirkan Karya / Proyek Siswa (untuk Jurnal &amp; Galeri /karya)</summary>
        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
          <input v-model="form.project_title" placeholder="Judul Karya (mis. Game Tangkap Bintang)" :class="inputCls" />
          <select v-model="form.portfolio_category" :class="inputCls"><option value="game">Game Dev</option><option value="website">Website</option><option value="mobile_app">Mobile App</option><option value="robotik_iot">Robotik &amp; IoT</option><option value="desain_animasi">Desain &amp; Animasi</option><option value="lainnya">Lainnya</option></select>
          <input v-model="form.project_url" type="url" placeholder="Link Demo Proyek (Scratch/GitHub/Drive)" :class="inputCls" />
          <input type="file" accept="image/jpeg,image/png" :class="inputCls" @change="form.attachment = $event.target.files?.[0] || null" />
          <label v-if="canCuratePortfolio" class="flex items-center gap-2 text-xs font-semibold sm:col-span-2"><input v-model="form.is_featured_portfolio" type="checkbox" /> Tampilkan karya unggulan ini di Galeri Publik (/karya)</label>
          <p v-else class="text-[11px] text-on-surface-variant sm:col-span-2">Karya akan langsung tampil di Jurnal Belajar Orang Tua, dan dapat ditayangkan ke galeri publik /karya setelah dikurasi Koordinator/Management.</p>
        </div>
      </details>
      <p v-if="formError" class="text-error">{{ formError }}</p>
      <p v-if="notice" class="text-primary">{{ notice }}</p>
      <button type="submit" :disabled="saving" class="min-h-[44px] w-full rounded-lg bg-primary px-space-md py-2.5 font-label-md text-label-md text-on-primary disabled:opacity-60 sm:w-auto">
        {{ saving ? 'Menyimpan…' : 'Simpan catatan' }}
      </button>
    </form>

    <p v-if="loading" class="text-on-surface-variant">Memuat…</p>
    <p v-else-if="!notes.length" class="rounded-xl border border-dashed border-outline-variant p-space-md text-center text-on-surface-variant">
      Belum ada catatan.
    </p>

    <ul v-else class="space-y-space-sm">
      <li v-for="n in notes" :key="n.id" class="rounded-xl border border-outline-variant bg-white p-space-md">
        <div class="flex flex-wrap items-baseline justify-between gap-x-space-sm">
          <span class="font-title-md text-title-md text-on-surface">{{ n.student?.name }}</span>
          <span class="font-label-md text-label-md text-on-surface-variant">
            {{ formatDateShort(n.class_session?.date) }} · Pertemuan {{ n.class_session?.meeting_no }}
          </span>
        </div>
        <template v-if="editingId === n.id">
          <textarea v-model="editText" rows="3" maxlength="2000" :class="[inputCls, 'mt-space-xs']" />
          <div class="mt-space-xs flex gap-space-sm">
            <button class="rounded-lg bg-primary px-space-md py-2 text-on-primary" @click="saveEdit(n)">Simpan</button>
            <button class="rounded-lg border border-outline-variant px-space-md py-2" @click="editingId = null">Batal</button>
          </div>
        </template>
        <p v-else class="mt-space-xs whitespace-pre-line font-body-md text-body-md text-on-surface">{{ n.note }}</p>
        <div v-if="n.project_title || n.attachment_url" class="mt-2 flex flex-wrap items-center gap-3 rounded-lg bg-blue-50/60 p-2.5 text-xs">
          <img v-if="n.attachment_url" :src="n.attachment_url" :alt="n.project_title || 'Karya siswa'" class="h-14 w-14 rounded-lg object-cover" />
          <div class="flex-1">
            <b v-if="n.project_title" class="text-[#0B2A5B]">{{ n.project_title }}</b>
            <a v-if="n.project_url" :href="n.project_url" target="_blank" rel="noopener" class="ml-2 font-bold text-blue-700 underline">Buka Demo</a>
          </div>
          <button v-if="canCuratePortfolio && n.project_title" type="button" class="rounded-full px-3 py-1 text-[11px] font-bold" :class="n.is_featured_portfolio ? 'bg-emerald-600 text-white' : 'border border-outline-variant bg-white text-slate-700'" @click="toggleFeature(n)">
            {{ n.is_featured_portfolio ? 'Tayang di /karya' : 'Tampilkan di /karya' }}
          </button>
        </div>
        <div class="mt-space-xs flex items-center justify-between font-label-md text-label-md text-on-surface-variant">
          <span>oleh {{ n.trainer?.name }}</span>
          <button v-if="canWrite && isMine(n) && editingId !== n.id" class="text-primary underline" @click="startEdit(n)">Ubah</button>
        </div>
      </li>
    </ul>
  </div>
</template>
