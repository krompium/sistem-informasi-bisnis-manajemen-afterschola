<script setup>
// Searchable Bandung reference school combobox with inline "Add new school" creation.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import api from '@/lib/api'
import { apiErrorMessage } from '@/lib/apiError'

const props = defineProps({
  modelValue: { type: String, default: '' },
  educationLevel: { type: String, default: '' }, // sd | smp | sma | ''
  id: { type: String, default: undefined },
  placeholder: { type: String, default: 'Cari atau ketik asal sekolah (mis. SDN 035 Soka)...' },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'select'])

const rootEl = ref(null)
const open = ref(false)
const loading = ref(false)
const creating = ref(false)
const items = ref([])
const inlineError = ref('')
let debounceTimer = null

const queryText = computed(() => String(props.modelValue || '').trim())
const exactMatch = computed(() =>
  items.value.some((s) => s.name.trim().toLowerCase() === queryText.value.toLowerCase()),
)
const canCreateInline = computed(() => queryText.value.length >= 3 && !exactMatch.value)

async function fetchSchools(q = '') {
  loading.value = true
  inlineError.value = ''
  try {
    const { data } = await api.get('/public/reference-schools', {
      params: {
        q: q.trim() || undefined,
        education_level: props.educationLevel || undefined,
        limit: 20,
      },
    })
    items.value = Array.isArray(data?.data) ? data.data : []
  } catch {
    items.value = []
  } finally {
    loading.value = false
  }
}

function scheduleSearch(q) {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => fetchSchools(q), 200)
}

function onInput(e) {
  const val = e.target.value
  emit('update:modelValue', val)
  open.value = true
  scheduleSearch(val)
}

function onFocus() {
  if (props.disabled) return
  open.value = true
  fetchSchools(queryText.value)
}

function chooseSchool(school) {
  emit('update:modelValue', school.name)
  emit('select', school)
  open.value = false
}

async function addInlineSchool() {
  if (!canCreateInline.value || creating.value) return
  creating.value = true
  inlineError.value = ''
  try {
    const level = ['sd', 'smp', 'sma'].includes(props.educationLevel) ? props.educationLevel : 'sd'
    const { data } = await api.post('/public/reference-schools', {
      name: queryText.value,
      education_level: level,
      city: 'Kota Bandung',
    })
    const created = data?.data || { name: queryText.value, education_level: level }
    items.value = [created, ...items.value.filter((x) => x.name !== created.name)]
    chooseSchool(created)
  } catch (err) {
    inlineError.value = apiErrorMessage(err, 'Gagal menambahkan sekolah baru.')
  } finally {
    creating.value = false
  }
}

function onDocClick(e) {
  if (rootEl.value && !rootEl.value.contains(e.target)) {
    open.value = false
  }
}

watch(
  () => props.educationLevel,
  () => {
    if (open.value) fetchSchools(queryText.value)
  },
)

onMounted(() => document.addEventListener('click', onDocClick))
onBeforeUnmount(() => {
  clearTimeout(debounceTimer)
  document.removeEventListener('click', onDocClick)
})
</script>

<template>
  <div ref="rootEl" class="relative w-full">
    <div class="relative">
      <input
        :id="id"
        :value="modelValue"
        type="text"
        autocomplete="organization"
        :required="required"
        :disabled="disabled"
        :placeholder="placeholder"
        class="min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 pr-9 text-sm text-slate-800 shadow-xs placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100 disabled:bg-slate-50"
        @input="onInput"
        @focus="onFocus"
        @keydown.esc="open = false"
      />
      <span class="material-symbols-outlined pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-[18px] text-slate-400" aria-hidden="true">
        school
      </span>
    </div>

    <div
      v-if="open && !disabled"
      class="absolute left-0 right-0 z-40 mt-1 max-h-60 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl"
      role="listbox"
    >
      <p v-if="loading" class="px-3 py-2 text-xs text-slate-500">Mencari daftar sekolah Bandung…</p>
      <template v-else>
        <button
          v-for="s in items"
          :key="s.id || s.name"
          type="button"
          class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-xs transition hover:bg-blue-50"
          @click="chooseSchool(s)"
        >
          <span class="font-semibold text-slate-800">{{ s.name }}</span>
          <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase text-slate-600">
            {{ s.district || s.city || s.education_level }}
          </span>
        </button>

        <p v-if="!items.length && !canCreateInline" class="px-3 py-2 text-xs text-slate-500">
          Ketik minimal 3 huruf nama sekolah untuk mencari atau menambahkan sekolah baru.
        </p>

        <button
          v-if="canCreateInline"
          type="button"
          :disabled="creating"
          class="mt-1 flex w-full items-center gap-2 rounded-xl border border-dashed border-blue-300 bg-blue-50/70 px-3 py-2 text-left text-xs font-bold text-blue-800 hover:bg-blue-100 disabled:opacity-60"
          @click="addInlineSchool"
        >
          <span class="material-symbols-outlined text-[16px]" aria-hidden="true">add_circle</span>
          <span>{{ creating ? 'Menambahkan sekolah…' : 'Tambah "' + queryText + '" ke daftar sekolah' }}</span>
        </button>

        <p v-if="inlineError" class="px-3 py-1.5 text-[11px] font-semibold text-red-600">{{ inlineError }}</p>
      </template>
    </div>
  </div>
</template>
