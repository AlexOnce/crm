<template>
  <div class="space-y-5">
    <!-- 1. CABECERA COMPACTA -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-xs">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3.5">
          <div class="w-11 h-11 rounded-xl bg-sky-100 dark:bg-sky-900/30 flex items-center justify-center text-sky-700 dark:text-sky-400 shrink-0">
            <Bell class="w-5 h-5" />
          </div>
          <div>
            <div class="flex items-center flex-wrap gap-2">
              <h2 class="text-lg font-bold text-slate-800 dark:text-white">Avisos App TAMep</h2>
              <span
                :class="serverStatus.fcm_configured
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'
                  : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800'"
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
              >
                <span
                  :class="serverStatus.fcm_configured ? 'bg-emerald-500' : 'bg-amber-500'"
                  class="w-1.5 h-1.5 rounded-full mr-1.5"
                ></span>
                {{ serverStatus.fcm_configured ? 'Push FCM Activo' : 'Push FCM Pendiente' }}
              </span>
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
              Publica avisos, alertas de vuelo y promociones directamente en la app móvil.
            </p>
          </div>
        </div>

        <button
          @click="refreshAll"
          :disabled="loadingExtensions || loadingHistory"
          class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition-colors disabled:opacity-50 cursor-pointer self-start sm:self-auto"
        >
          <RefreshCw :class="{ 'animate-spin': loadingExtensions || loadingHistory }" class="w-3.5 h-3.5" />
          <span>Actualizar</span>
        </button>
      </div>

      <!-- Métricas esenciales -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-4 pt-4 border-t border-slate-100 dark:border-slate-800">
        <div class="bg-slate-50 dark:bg-slate-800/50 px-3.5 py-2.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-[11px] text-slate-500 dark:text-slate-400 font-medium block">Pasajeros</span>
          <span class="text-xl font-bold text-slate-800 dark:text-white">{{ passengerCount }}</span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 px-3.5 py-2.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-[11px] text-slate-500 dark:text-slate-400 font-medium block">Corporativos</span>
          <span class="text-xl font-bold text-emerald-600 dark:text-emerald-400">{{ corporateCount }}</span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 px-3.5 py-2.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-[11px] text-slate-500 dark:text-slate-400 font-medium block">Con Push FCM</span>
          <span class="text-xl font-bold text-sky-600 dark:text-sky-400">{{ pushReadyCount }}</span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 px-3.5 py-2.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-[11px] text-slate-500 dark:text-slate-400 font-medium block">Avisos Enviados</span>
          <span class="text-xl font-bold text-slate-800 dark:text-white">{{ pagination.total || broadcasts.length }}</span>
        </div>
      </div>
    </div>

    <!-- 2. REDACCIÓN Y VISTA PREVIA -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
      <!-- Formulario y destinatarios (7 columnas) -->
      <div class="lg:col-span-7">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
          <h3 class="text-sm font-bold text-slate-800 dark:text-white flex items-center gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
            <Send class="w-4 h-4 text-sky-600 dark:text-sky-400" />
            <span>Nuevo Aviso o Promoción</span>
          </h3>

          <!-- Título y Categoría -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2 space-y-1">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Título <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.title"
                type="text"
                placeholder="Ej. Promoción Especial en Vuelos Nacionales"
                class="w-full px-3.5 py-2 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-transparent"
              />
            </div>
            <div class="space-y-1">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Categoría
              </label>
              <select
                v-model="form.category"
                class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-transparent"
              >
                <option value="aviso">Aviso General</option>
                <option value="promocion">Promoción</option>
                <option value="alerta">Alerta Operativa</option>
                <option value="vuelo">Estado de Vuelo</option>
              </select>
            </div>
          </div>

          <!-- Plantillas rápidas -->
          <div class="flex flex-wrap items-center gap-1.5">
            <span class="text-[11px] font-semibold text-slate-400 mr-1">Plantillas:</span>
            <button
              v-for="(tpl, idx) in quickTemplates"
              :key="idx"
              type="button"
              @click="applyTemplate(tpl)"
              class="px-2.5 py-1 text-[11px] font-medium rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-sky-50 hover:border-sky-300 dark:hover:bg-sky-950/40 text-slate-700 dark:text-slate-300 transition-colors cursor-pointer"
            >
              {{ tpl.label }}
            </button>
          </div>

          <!-- Mensaje -->
          <div class="space-y-1">
            <div class="flex items-center justify-between">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Mensaje <span class="text-rose-500">*</span>
              </label>
              <span class="text-[11px] text-slate-400">{{ form.message.length }} / 2000</span>
            </div>
            <textarea
              v-model="form.message"
              rows="4"
              placeholder="Escribe el detalle del aviso, alerta o promoción..."
              class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-transparent"
            ></textarea>
          </div>

          <!-- Imagen opcional (compacta) -->
          <div>
            <div
              v-if="!form.image_url"
              class="border border-dashed border-slate-300 dark:border-slate-700 hover:border-sky-400 rounded-xl px-4 py-3 flex items-center justify-between gap-3 cursor-pointer bg-slate-50/60 dark:bg-slate-800/30 transition-colors"
              @click="$refs.fileInput.click()"
            >
              <input
                ref="fileInput"
                type="file"
                accept="image/*"
                class="hidden"
                @change="handleFileUpload"
              />
              <div class="flex items-center gap-2.5 min-w-0">
                <Upload :class="{ 'animate-bounce': uploadingImage }" class="w-4 h-4 text-slate-400 shrink-0" />
                <span class="text-xs font-medium text-slate-600 dark:text-slate-300 truncate">
                  {{ uploadingImage ? 'Subiendo imagen...' : 'Adjuntar imagen opcional (JPG, PNG, WEBP · máx. 10 MB)' }}
                </span>
              </div>
              <span class="text-xs font-semibold text-sky-600 dark:text-sky-400 shrink-0">Seleccionar</span>
            </div>

            <div v-else class="rounded-xl border border-slate-200 dark:border-slate-700 p-2 bg-slate-50 dark:bg-slate-800 flex items-center justify-between gap-3">
              <div class="flex items-center gap-3 min-w-0">
                <img :src="imagePreviewUrl" alt="Adjunto" class="w-11 h-11 rounded-lg object-cover border border-slate-200 dark:border-slate-700 shrink-0" />
                <div class="min-w-0">
                  <span class="text-xs font-semibold text-slate-800 dark:text-slate-200 block truncate">Imagen adjunta</span>
                  <a :href="form.image_url" target="_blank" class="text-[11px] text-sky-600 hover:underline inline-flex items-center gap-1">
                    <span>Ver original</span>
                    <ExternalLink class="w-3 h-3" />
                  </a>
                </div>
              </div>
              <button
                type="button"
                @click="removeImage"
                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors cursor-pointer"
                title="Quitar imagen"
              >
                <Trash2 class="w-4 h-4" />
              </button>
            </div>
          </div>

          <!-- Destinatarios -->
          <div class="space-y-3 pt-3 border-t border-slate-100 dark:border-slate-800">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <label class="text-xs font-semibold text-slate-700 dark:text-slate-300">
                  Destinatarios <span class="text-rose-500">*</span>
                </label>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300">
                  {{ selectedExtensions.length }} seleccionados
                </span>
              </div>

              <div class="flex items-center flex-wrap gap-1.5">
                <button
                  type="button"
                  @click="selectAllExtensions"
                  class="px-2 py-1 text-[11px] rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-medium cursor-pointer"
                >
                  Visibles ({{ filteredExtensions.length }})
                </button>
                <button
                  type="button"
                  @click="selectPushExtensions"
                  class="px-2 py-1 text-[11px] rounded-lg border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 hover:bg-sky-100 text-sky-700 dark:text-sky-300 font-medium cursor-pointer"
                >
                  Con Push
                </button>
                <button
                  type="button"
                  @click="clearSelectedExtensions"
                  class="px-2 py-1 text-[11px] rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-400 font-medium cursor-pointer"
                >
                  Limpiar
                </button>
              </div>
            </div>

            <!-- Pestañas Pasajeros / Corporativos / Todos -->
            <div class="flex items-center gap-1 p-1 rounded-xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700">
              <button
                type="button"
                @click="setAudienceFilter('passenger')"
                :class="audienceFilter === 'passenger'
                  ? 'bg-sky-600 text-white shadow-xs'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-slate-700/60'"
                class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all cursor-pointer"
              >
                Pasajeros ({{ passengerCount }})
              </button>
              <button
                type="button"
                @click="setAudienceFilter('corporate')"
                :class="audienceFilter === 'corporate'
                  ? 'bg-emerald-600 text-white shadow-xs'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-slate-700/60'"
                class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all cursor-pointer"
              >
                Corporativos ({{ corporateCount }})
              </button>
              <button
                type="button"
                @click="setAudienceFilter('all')"
                :class="audienceFilter === 'all'
                  ? 'bg-slate-700 text-white shadow-xs'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-slate-700/60'"
                class="py-1.5 px-3 rounded-lg text-xs font-bold transition-all cursor-pointer"
              >
                Todos ({{ extensions.length }})
              </button>
            </div>

            <!-- Búsqueda + Filtro PDF en una sola fila limpia -->
            <div class="flex flex-col sm:flex-row gap-2">
              <div class="relative flex-1">
                <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                <input
                  v-model="extensionSearch"
                  type="text"
                  placeholder="Buscar por nombre o carnet (CI)..."
                  class="w-full pl-8 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-sky-500"
                />
              </div>

              <div class="flex items-center gap-1.5 shrink-0">
                <input
                  ref="pdfFilterInput"
                  type="file"
                  accept="application/pdf,.pdf"
                  class="hidden"
                  @change="handlePdfCiFilterUpload"
                />
                <button
                  type="button"
                  @click="$refs.pdfFilterInput.click()"
                  :disabled="loadingPdfFilter"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 hover:bg-sky-100 text-sky-700 dark:text-sky-300 text-xs font-semibold transition cursor-pointer disabled:opacity-50"
                >
                  <Loader2 v-if="loadingPdfFilter" class="w-3.5 h-3.5 animate-spin" />
                  <FileText v-else class="w-3.5 h-3.5" />
                  <span>{{ loadingPdfFilter ? 'Leyendo PDF...' : (pdfFilterState ? 'Cambiar PDF' : 'Filtrar por PDF') }}</span>
                </button>
                <button
                  v-if="pdfFilterState"
                  type="button"
                  @click="clearPdfCiFilter"
                  class="px-2.5 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 text-slate-600 dark:text-slate-300 text-xs font-semibold cursor-pointer"
                >
                  Quitar
                </button>
              </div>
            </div>

            <!-- Resumen breve solo cuando hay un PDF cargado -->
            <div
              v-if="pdfFilterState"
              class="px-3 py-2 rounded-xl bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/70 dark:border-sky-800/60 flex items-center justify-between flex-wrap gap-2 text-[11px]"
            >
              <span class="font-medium text-slate-700 dark:text-slate-200">
                {{ pdfFilterState.fileName }}
                <span v-if="pdfFilterState.flightNumber" class="font-mono text-sky-700 dark:text-sky-300">
                  (Vuelo {{ pdfFilterState.flightNumber }})
                </span>
                · {{ pdfFilterState.totalCis }} CI(s)
              </span>
              <span
                :class="pdfFilterState.matchedCount > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'"
                class="font-bold"
              >
                {{ pdfFilterState.matchedCount }} coincidencia(s)
              </span>
            </div>

            <!-- Lista de usuarios limpia (sin estado SIP ni badges repetidos) -->
            <div v-if="filteredExtensions.length > 0" class="max-h-60 overflow-y-auto pr-1 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 bg-slate-50/50 dark:bg-slate-900/50">
              <label
                v-for="ext in filteredExtensions"
                :key="ext.extension"
                :class="selectedExtensions.includes(ext.extension)
                  ? 'border-sky-500 bg-sky-50/50 dark:bg-sky-950/30 dark:border-sky-500'
                  : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-800'"
                class="flex items-center gap-2.5 p-2.5 rounded-xl border cursor-pointer hover:border-sky-300 dark:hover:border-sky-600 transition-all select-none"
              >
                <input
                  type="checkbox"
                  :value="ext.extension"
                  v-model="selectedExtensions"
                  class="rounded text-sky-600 focus:ring-sky-500 border-slate-300 dark:border-slate-600 w-3.5 h-3.5 shrink-0"
                />
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between gap-1">
                    <span class="text-xs font-bold text-slate-800 dark:text-white truncate">
                      {{ ext.name || `Usuario ${ext.extension}` }}
                    </span>
                    <button
                      type="button"
                      @click.stop.prevent="editUserCi(ext)"
                      class="p-1 rounded text-slate-400 hover:text-sky-600 hover:bg-sky-50 dark:hover:bg-sky-950/40 transition shrink-0 cursor-pointer"
                      title="Editar CI o clasificación"
                    >
                      <Edit3 class="w-3 h-3" />
                    </button>
                  </div>
                  <div class="flex items-center gap-1.5 mt-0.5 text-[10px] flex-wrap">
                    <span
                      v-if="ext.ci"
                      class="px-1.5 py-0.2 rounded bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 font-mono font-bold"
                    >
                      CI: {{ ext.ci }}
                    </span>
                    <span class="text-slate-400 font-mono">#{{ ext.extension }}</span>
                    <span
                      v-if="audienceFilter === 'all'"
                      :class="isCorporateUser(ext)
                        ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300'
                        : 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300'"
                      class="px-1.5 py-0.2 rounded font-bold"
                    >
                      {{ isCorporateUser(ext) ? 'Corp.' : 'Pasajero' }}
                    </span>
                    <span
                      v-if="ext.has_push"
                      class="px-1.5 py-0.2 rounded bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 font-bold"
                    >
                      Push
                    </span>
                  </div>
                </div>
              </label>
            </div>
            <div v-else class="text-center py-6 text-xs text-slate-400 border border-dashed border-slate-200 dark:border-slate-800 rounded-xl">
              {{ loadingExtensions ? 'Cargando usuarios...' : 'No se encontraron usuarios en esta vista.' }}
            </div>
          </div>
        </div>
      </div>

      <!-- Vista Previa y Botón de Envío (5 columnas) -->
      <div class="lg:col-span-5">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4 lg:sticky lg:top-4">
          <h3 class="text-sm font-bold text-slate-800 dark:text-white flex items-center gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
            <Eye class="w-4 h-4 text-sky-600 dark:text-sky-400" />
            <span>Vista Previa en App</span>
          </h3>

          <!-- Mockup limpio estilo App TAMep -->
          <div class="bg-slate-950 rounded-3xl p-4 border-4 border-slate-800 shadow-lg text-slate-100 space-y-3">
            <div class="flex items-center justify-between pb-2 border-b border-slate-800 text-[11px] text-slate-400">
              <span class="flex items-center gap-1.5 font-semibold text-slate-200">
                <span class="w-2 h-2 rounded-full bg-sky-400"></span>
                <span>TAMep • {{ form.category === 'promocion' ? 'Anuncios' : 'Avisos' }}</span>
              </span>
              <span>Ahora</span>
            </div>

            <div class="bg-slate-900 rounded-2xl overflow-hidden border border-slate-800">
              <div v-if="form.image_url || form.local_preview" class="bg-black/40 border-b border-slate-800">
                <img :src="imagePreviewUrl" alt="Imagen del aviso" class="w-full max-h-44 object-cover" />
              </div>

              <div class="p-3.5 space-y-2">
                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-sky-500/20 text-sky-300">
                  {{ categoryLabel(form.category) }}
                </span>

                <h4 class="text-sm font-bold text-white leading-snug">
                  {{ form.title || 'Título del aviso o promoción' }}
                </h4>

                <p class="text-xs text-slate-300 whitespace-pre-line leading-relaxed">
                  {{ form.message || 'Aquí se mostrará el texto del comunicado tal como lo recibirá el usuario en la app móvil.' }}
                </p>

                <div class="pt-2 border-t border-slate-800">
                  <div class="w-full py-2 px-3 rounded-xl bg-sky-600 text-white text-xs font-bold text-center">
                    Contactar con Agente de Ventas
                  </div>
                </div>
              </div>
            </div>
          </div>

          <button
            @click="submitBroadcast"
            :disabled="sending || selectedExtensions.length === 0 || !form.title.trim() || !form.message.trim()"
            class="w-full py-3 px-4 rounded-xl font-bold text-sm text-white bg-sky-600 hover:bg-sky-700 transition-all shadow-sm disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2 cursor-pointer"
          >
            <Loader2 v-if="sending" class="w-4 h-4 animate-spin" />
            <Send v-else class="w-4 h-4" />
            <span>{{ sending ? 'Publicando...' : `Publicar a ${selectedExtensions.length} usuario(s)` }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- 3. HISTORIAL DE AVISOS -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
        <h3 class="text-sm font-bold text-slate-800 dark:text-white">Historial de Avisos</h3>
        <button
          @click="fetchBroadcasts(1)"
          :disabled="loadingHistory"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 cursor-pointer"
        >
          <RefreshCw :class="{ 'animate-spin': loadingHistory }" class="w-3.5 h-3.5" />
          <span>Actualizar</span>
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-800">
            <tr>
              <th class="py-3 px-4">Fecha</th>
              <th class="py-3 px-4">Aviso</th>
              <th class="py-3 px-4">Mensaje</th>
              <th class="py-3 px-4 text-center">Imagen</th>
              <th class="py-3 px-4 text-center">Entrega</th>
              <th class="py-3 px-4 text-center">Estado</th>
              <th class="py-3 px-4 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
            <tr v-if="loadingHistory && broadcasts.length === 0">
              <td colspan="7" class="text-center py-8 text-slate-400">
                <Loader2 class="w-5 h-5 animate-spin mx-auto mb-2" />
                Cargando historial...
              </td>
            </tr>
            <tr v-else-if="broadcasts.length === 0">
              <td colspan="7" class="text-center py-8 text-slate-400">
                No se han enviado avisos aún.
              </td>
            </tr>
            <tr
              v-for="b in broadcasts"
              :key="b.id"
              class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors"
            >
              <td class="py-3 px-4 whitespace-nowrap text-slate-500">
                {{ formatDate(b.created_at) }}
              </td>
              <td class="py-3 px-4">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span class="font-bold text-slate-800 dark:text-white">{{ b.title }}</span>
                  <span
                    v-if="b.category"
                    class="px-1.5 py-0.2 rounded text-[10px] font-semibold bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300"
                  >
                    {{ categoryLabel(b.category) }}
                  </span>
                  <span
                    v-if="b.target_audience"
                    :class="b.target_audience === 'corporate'
                      ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300'
                      : (b.target_audience === 'mixed'
                        ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300'
                        : 'bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300')"
                    class="px-1.5 py-0.2 rounded text-[10px] font-semibold"
                  >
                    {{ audienceLabel(b.target_audience) }}
                  </span>
                </div>
                <span v-if="b.read_count !== undefined" class="text-[11px] text-slate-400">
                  Leídos: {{ b.read_count }} · Chats: {{ b.chat_started_count || 0 }}
                </span>
              </td>
              <td class="py-3 px-4 max-w-xs truncate" :title="b.message">
                {{ b.message }}
              </td>
              <td class="py-3 px-4 text-center">
                <a
                  v-if="b.image_url"
                  :href="b.image_url"
                  target="_blank"
                  class="inline-flex items-center gap-1 text-sky-600 hover:text-sky-700 text-xs font-semibold"
                >
                  <ExternalLink class="w-3.5 h-3.5" />
                  <span>Ver</span>
                </a>
                <span v-else class="text-slate-400">-</span>
              </td>
              <td class="py-3 px-4 text-center whitespace-nowrap">
                <span class="font-bold text-emerald-600 dark:text-emerald-400">{{ b.sent_count }}</span>
                <span class="text-slate-400"> / {{ b.total_extensions }}</span>
              </td>
              <td class="py-3 px-4 text-center">
                <span
                  :class="{
                    'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400': b.status === 'completed',
                    'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400': b.status === 'partial',
                    'bg-rose-100 text-rose-700 dark:bg-rose-950/50 dark:text-rose-400': b.status === 'failed',
                  }"
                  class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                >
                  {{ b.status === 'completed' ? 'Enviado' : b.status === 'partial' ? 'Parcial' : 'Fallido' }}
                </span>
              </td>
              <td class="py-3 px-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    @click="viewDetails(b)"
                    class="p-1.5 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 transition-colors cursor-pointer"
                    title="Ver destinatarios"
                  >
                    <Eye class="w-3.5 h-3.5" />
                  </button>
                  <button
                    v-if="b.failed_count > 0"
                    @click="retryFailed(b)"
                    class="p-1.5 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/30 hover:bg-amber-100 text-amber-600 dark:text-amber-400 transition-colors cursor-pointer"
                    title="Reintentar envíos fallidos"
                  >
                    <RotateCcw class="w-3.5 h-3.5" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Paginación -->
      <div v-if="pagination.last_page > 1" class="p-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs">
        <span class="text-slate-500">Página {{ pagination.current_page }} de {{ pagination.last_page }}</span>
        <div class="flex items-center gap-1">
          <button
            :disabled="pagination.current_page <= 1"
            @click="fetchBroadcasts(pagination.current_page - 1)"
            class="px-2.5 py-1 rounded border border-slate-200 dark:border-slate-700 disabled:opacity-40 cursor-pointer"
          >
            Anterior
          </button>
          <button
            :disabled="pagination.current_page >= pagination.last_page"
            @click="fetchBroadcasts(pagination.current_page + 1)"
            class="px-2.5 py-1 rounded border border-slate-200 dark:border-slate-700 disabled:opacity-40 cursor-pointer"
          >
            Siguiente
          </button>
        </div>
      </div>
    </div>

    <!-- 4. MODAL DE DETALLE -->
    <div
      v-if="selectedBroadcast"
      class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-2xl w-full border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
          <div>
            <h3 class="text-base font-bold text-slate-800 dark:text-white">{{ selectedBroadcast.title }}</h3>
            <span class="text-xs text-slate-500">Aviso #{{ selectedBroadcast.id }} · {{ formatDate(selectedBroadcast.created_at) }}</span>
          </div>
          <button
            @click="selectedBroadcast = null"
            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="p-5 space-y-4 overflow-y-auto flex-1">
          <div class="bg-slate-50 dark:bg-slate-800/60 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
            <p class="text-xs text-slate-800 dark:text-slate-200 whitespace-pre-line leading-relaxed">{{ selectedBroadcast.message }}</p>
            <div v-if="selectedBroadcast.image_url" class="mt-3">
              <a :href="selectedBroadcast.image_url" target="_blank" class="text-xs text-sky-600 hover:underline inline-flex items-center gap-1 font-semibold">
                <ExternalLink class="w-3.5 h-3.5" />
                <span>Ver imagen adjunta</span>
              </a>
            </div>
          </div>

          <div>
            <h4 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2">
              Destinatarios ({{ selectedBroadcast.recipients?.length || 0 }})
            </h4>
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden">
              <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 border-b border-slate-200 dark:border-slate-800">
                  <tr>
                    <th class="py-2.5 px-3">Usuario</th>
                    <th class="py-2.5 px-3">Estado</th>
                    <th class="py-2.5 px-3">Lectura</th>
                    <th class="py-2.5 px-3">Detalle</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                  <tr v-for="r in selectedBroadcast.recipients" :key="r.id">
                    <td class="py-2.5 px-3">
                      <div class="font-bold text-slate-800 dark:text-white">{{ r.extension_name || `Usuario ${r.extension}` }}</div>
                      <div class="text-[10px] font-mono text-slate-400">#{{ r.extension }}</div>
                    </td>
                    <td class="py-2.5 px-3">
                      <span
                        :class="r.status === 'sent'
                          ? 'text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/50'
                          : 'text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/50'"
                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase inline-flex items-center gap-0.5"
                      >
                        <Check v-if="r.status === 'sent'" class="w-3 h-3" />
                        <X v-else class="w-3 h-3" />
                        <span>{{ r.status === 'sent' ? 'Enviado' : 'Fallido' }}</span>
                      </span>
                    </td>
                    <td class="py-2.5 px-3 whitespace-nowrap text-[10px]">
                      <span :class="r.read_at ? 'text-emerald-600 dark:text-emerald-400 font-semibold' : 'text-slate-400'">
                        {{ r.read_at ? 'Leído' : 'Pendiente' }}
                      </span>
                      <div v-if="r.chat_started_at" class="text-sky-600 dark:text-sky-400 font-bold">
                        Inició chat
                      </div>
                    </td>
                    <td class="py-2.5 px-3 text-slate-500 text-[11px] break-words whitespace-normal max-w-sm">
                      {{ r.response_message || '-' }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="p-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30 flex justify-end">
          <button
            @click="selectedBroadcast = null"
            class="px-4 py-2 text-xs font-semibold rounded-xl bg-slate-200 dark:bg-slate-700 text-slate-800 dark:text-white hover:bg-slate-300 dark:hover:bg-slate-600 cursor-pointer"
          >
            Cerrar
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import api from '@/api/client';
import Swal from 'sweetalert2';
import {
  Bell, Send, Upload, RefreshCw, Eye, Search,
  Trash2, ExternalLink, Loader2, Check, X, RotateCcw, FileText, Edit3
} from 'lucide-vue-next';

const serverStatus = ref({
  fcm_configured: false,
  push_ready_count: 0,
  source_extension: '1',
});

const extensions = ref([]);
const loadingExtensions = ref(false);
const selectedExtensions = ref([]);
const extensionSearch = ref('');
const audienceFilter = ref('passenger');
const loadingPdfFilter = ref(false);
const pdfFilterState = ref(null);

const form = ref({
  title: '',
  category: 'aviso',
  cta_label: 'Contactar con Agente de Ventas',
  source_extension: '1',
  message: '',
  image_url: '',
  image_path: '',
  image_size: 0,
  image_mime: '',
  image_name: '',
  local_preview: '',
});

const uploadingImage = ref(false);
const sending = ref(false);

const broadcasts = ref([]);
const loadingHistory = ref(false);
const selectedBroadcast = ref(null);
const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
});

const quickTemplates = [
  {
    label: 'Promoción',
    category: 'promocion',
    title: 'Promoción Especial TAMep',
    message: 'Aprovecha nuestras tarifas promocionales en vuelos nacionales. Consulta destinos, fechas y disponibilidad con un agente de ventas.',
  },
  {
    label: 'Vuelo Demorado',
    category: 'vuelo',
    title: 'Aviso de Itinerario: Vuelo Demorado',
    message: 'Estimado pasajero, le informamos que el vuelo programado para hoy presenta una demora de itinerario. Si requiere asistencia o reprogramación, contáctese con nuestro equipo.',
  },
  {
    label: 'Alerta Operativa',
    category: 'alerta',
    title: 'Alerta Importante TAMep',
    message: 'Comunicamos a nuestros pasajeros una actualización importante en nuestras operaciones de vuelo. Ante cualquier consulta estamos a su disposición.',
  },
  {
    label: 'Nuevas Rutas',
    category: 'promocion',
    title: 'Nuevos Itinerarios Disponibles',
    message: 'Ya puedes consultar y reservar tus pasajes en nuestras rutas habilitadas de la semana. Escribe a un agente de ventas para cotizar tu viaje.',
  },
];

function categoryLabel(cat) {
  const map = { aviso: 'Aviso', promocion: 'Promoción', alerta: 'Alerta', vuelo: 'Vuelo' };
  return map[cat] || 'Aviso';
}

function audienceLabel(aud) {
  const map = { passenger: 'Pasajeros', corporate: 'Corporativos', mixed: 'Mixto' };
  return map[aud] || 'Pasajeros';
}

const imagePreviewUrl = computed(() => {
  if (form.value.local_preview) return form.value.local_preview;
  if (form.value.image_path) return `/storage/${form.value.image_path}`;
  return form.value.image_url;
});

const pushReadyCount = computed(() => {
  const fromList = extensions.value.filter(e => e.has_push).length;
  return fromList > 0 ? fromList : (serverStatus.value.push_ready_count || 0);
});

function normalizeCi(value) {
  return String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}

function isCorporateEmail(email) {
  return /^[a-z0-9._%+-]+@tamep(\.[a-z0-9.-]+)?$/i.test(String(email || '').trim());
}

function isCorporateUser(ext) {
  if (!ext) return false;
  if (ext.user_type === 'corporate') return true;
  if (ext.user_type === 'passenger') return false;
  const num = Number(ext.extension);
  if (Number.isInteger(num) && num >= 1000 && num <= 1999) return true;
  return isCorporateEmail(ext.email);
}

const passengerCount = computed(() => extensions.value.filter(e => !isCorporateUser(e)).length);
const corporateCount = computed(() => extensions.value.filter(e => isCorporateUser(e)).length);

function setAudienceFilter(tab) {
  audienceFilter.value = tab;
  if (tab === 'passenger') {
    const allowed = new Set(extensions.value.filter(e => !isCorporateUser(e)).map(e => e.extension));
    selectedExtensions.value = selectedExtensions.value.filter(ext => allowed.has(ext));
  } else if (tab === 'corporate') {
    const allowed = new Set(extensions.value.filter(e => isCorporateUser(e)).map(e => e.extension));
    selectedExtensions.value = selectedExtensions.value.filter(ext => allowed.has(ext));
  }
}

const filteredExtensions = computed(() => {
  const q = extensionSearch.value.trim().toLowerCase();
  const qNorm = normalizeCi(q);
  let list = extensions.value;

  if (audienceFilter.value === 'passenger') {
    list = list.filter(e => !isCorporateUser(e));
  } else if (audienceFilter.value === 'corporate') {
    list = list.filter(e => isCorporateUser(e));
  }

  if (pdfFilterState.value?.matchedExtensionsSet) {
    list = list.filter(e => pdfFilterState.value.matchedExtensionsSet.has(e.extension));
  }

  if (!q) return list;

  return list.filter(e =>
    (e.ci || '').toLowerCase().includes(q) ||
    (qNorm && normalizeCi(e.ci).includes(qNorm)) ||
    (e.name || '').toLowerCase().includes(q) ||
    (e.email || '').toLowerCase().includes(q) ||
    (e.extension || '').toLowerCase().includes(q)
  );
});

async function handlePdfCiFilterUpload(event) {
  const file = event.target.files?.[0];
  if (event.target) event.target.value = '';
  if (!file) return;

  loadingPdfFilter.value = true;
  const formData = new FormData();
  formData.append('pdf_file', file);

  try {
    const res = await api.post('/admin/broadcasts/import-pdf', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    const manifest = res.data?.manifest;
    const passengers = Array.isArray(manifest?.passengers) ? manifest.passengers : [];
    const pdfCis = [];
    const seenCi = new Set();

    for (const pax of passengers) {
      const rawCi = String(pax.dni || '').trim().toUpperCase();
      const normCi = normalizeCi(rawCi);
      if (normCi.length >= 4 && !seenCi.has(normCi)) {
        seenCi.add(normCi);
        pdfCis.push({ raw: rawCi, norm: normCi });
      }
    }

    if (pdfCis.length === 0) {
      Swal.fire('Sin carnets detectados', 'El PDF cargado no contiene números de carnet (CI) reconocibles.', 'warning');
      return;
    }

    const matchedExtensions = [];
    const matchedCiNorms = new Set();

    for (const ext of extensions.value) {
      const extCiNorm = normalizeCi(ext.ci);
      const extNumNorm = normalizeCi(ext.extension);
      const extNameNorm = normalizeCi(ext.name);

      for (const item of pdfCis) {
        if (
          (extCiNorm && (extCiNorm === item.norm || extCiNorm.includes(item.norm))) ||
          (extNumNorm.length >= 5 && extNumNorm === item.norm) ||
          (extNameNorm && extNameNorm.includes(item.norm))
        ) {
          matchedExtensions.push(ext.extension);
          matchedCiNorms.add(item.norm);
          break;
        }
      }
    }

    pdfFilterState.value = {
      fileName: file.name,
      flightNumber: manifest?.flight_number || '',
      totalCis: pdfCis.length,
      matchedCount: matchedExtensions.length,
      missingCis: pdfCis.filter(item => !matchedCiNorms.has(item.norm)).map(item => item.raw),
      matchedExtensionsSet: matchedExtensions.length > 0 ? new Set(matchedExtensions) : null,
    };

    selectedExtensions.value = matchedExtensions;

    Swal.fire({
      icon: matchedExtensions.length > 0 ? 'success' : 'info',
      title: matchedExtensions.length > 0 ? 'Destinatarios filtrados' : 'Sin coincidencias',
      text: matchedExtensions.length > 0
        ? `Se seleccionaron ${matchedExtensions.length} usuario(s) coincidentes con los ${pdfCis.length} CI(s) del PDF.`
        : `Se extrajeron ${pdfCis.length} CI(s) del PDF, pero ninguno coincide con los usuarios registrados.`,
      confirmButtonColor: '#0284c7',
    });
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Error procesando PDF',
      text: err.response?.data?.message || 'No se pudo leer el archivo PDF.',
      confirmButtonColor: '#0284c7',
    });
  } finally {
    loadingPdfFilter.value = false;
  }
}

function clearPdfCiFilter() {
  pdfFilterState.value = null;
  selectAllExtensions();
}

async function editUserCi(ext) {
  const currentType = isCorporateUser(ext) ? 'corporate' : 'passenger';
  const result = await Swal.fire({
    title: 'Editar CI y Clasificación',
    html: `
      <div class="text-left space-y-3">
        <p class="text-xs text-slate-600">Usuario: <strong>${ext.name || 'Usuario ' + ext.extension}</strong> (#${ext.extension})</p>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">N° de Carnet (CI)</label>
          <input id="swal-user-ci" type="text" value="${ext.ci || ''}" placeholder="Ej: 6789123" class="swal2-input !m-0 !w-full !text-sm" />
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Tipo de usuario</label>
          <select id="swal-user-type" class="swal2-select !m-0 !w-full !text-sm">
            <option value="passenger" ${currentType === 'passenger' ? 'selected' : ''}>Pasajero</option>
            <option value="corporate" ${currentType === 'corporate' ? 'selected' : ''}>Corporativo</option>
          </select>
        </div>
      </div>
    `,
    showCancelButton: true,
    confirmButtonColor: '#0284c7',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Guardar',
    cancelButtonText: 'Cancelar',
    preConfirm: () => ({
      ci: (document.getElementById('swal-user-ci')?.value || '').trim(),
      user_type: document.getElementById('swal-user-type')?.value || currentType,
    }),
  });

  if (!result.isConfirmed || !result.value) return;

  try {
    const res = await api.put(`/admin/callcenter/devices/${encodeURIComponent(ext.extension)}`, {
      ci: result.value.ci,
      user_type: result.value.user_type,
      display_name: ext.name || null,
    });
    if (res.data?.success) {
      ext.ci = res.data.device?.ci || '';
      ext.user_type = res.data.device?.user_type || result.value.user_type;
      Swal.fire({
        icon: 'success',
        title: 'Usuario actualizado',
        timer: 1500,
        showConfirmButton: false,
      });
    }
  } catch (err) {
    Swal.fire('Error', err.response?.data?.message || 'No se pudo actualizar el usuario.', 'error');
  }
}

function selectAllExtensions() {
  selectedExtensions.value = filteredExtensions.value.map(e => e.extension);
}

function selectPushExtensions() {
  selectedExtensions.value = filteredExtensions.value.filter(e => e.has_push).map(e => e.extension);
}

function clearSelectedExtensions() {
  selectedExtensions.value = [];
}

function applyTemplate(tpl) {
  form.value.title = tpl.title;
  form.value.message = tpl.message;
  if (tpl.category) form.value.category = tpl.category;
}

async function fetchServerStatus() {
  try {
    const res = await api.get('/admin/callcenter/status');
    if (res.data?.success) {
      serverStatus.value = {
        fcm_configured: !!res.data.fcm_configured,
        push_ready_count: Number(res.data.push_ready_count || 0),
        source_extension: res.data.source_extension || '1',
      };
      form.value.source_extension = res.data.source_extension || '1';
    }
  } catch {
    // Silencioso: no bloquear el formulario
  }
}

async function fetchExtensions() {
  loadingExtensions.value = true;
  try {
    const res = await api.get('/admin/callcenter/extensions');
    if (res.data?.success) {
      extensions.value = res.data.extensions || [];
      if (selectedExtensions.value.length === 0) {
        const visibleWithPush = filteredExtensions.value.filter(e => e.has_push);
        if (visibleWithPush.length > 0) {
          selectedExtensions.value = visibleWithPush.map(e => e.extension);
        } else if (filteredExtensions.value.length > 0) {
          selectAllExtensions();
        }
      }
    }
  } finally {
    loadingExtensions.value = false;
  }
}

async function fetchBroadcasts(page = 1) {
  loadingHistory.value = true;
  try {
    const res = await api.get('/admin/callcenter/broadcasts', { params: { page } });
    if (res.data?.success) {
      broadcasts.value = res.data.broadcasts.data || [];
      pagination.value = {
        current_page: res.data.broadcasts.current_page,
        last_page: res.data.broadcasts.last_page,
        total: res.data.broadcasts.total,
      };
    }
  } finally {
    loadingHistory.value = false;
  }
}

function refreshAll() {
  fetchServerStatus();
  fetchExtensions();
  fetchBroadcasts(1);
}

async function handleFileUpload(e) {
  const file = e.target.files?.[0];
  if (!file) return;

  form.value.local_preview = URL.createObjectURL(file);
  uploadingImage.value = true;
  const formData = new FormData();
  formData.append('image', file);

  try {
    const res = await api.post('/admin/callcenter/upload-image', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    if (res.data?.success) {
      form.value.image_url = res.data.image_url;
      form.value.image_path = res.data.image_path;
      form.value.image_size = res.data.image_size || 0;
      form.value.image_mime = res.data.image_mime || '';
      form.value.image_name = res.data.image_name || '';
    }
  } catch (err) {
    removeImage();
    Swal.fire({
      icon: 'error',
      title: 'Error al subir imagen',
      text: err.response?.data?.message || 'No se pudo subir la imagen.',
    });
  } finally {
    uploadingImage.value = false;
  }
}

function removeImage() {
  if (form.value.local_preview) {
    URL.revokeObjectURL(form.value.local_preview);
  }
  form.value.local_preview = '';
  form.value.image_url = '';
  form.value.image_path = '';
  form.value.image_size = 0;
  form.value.image_mime = '';
  form.value.image_name = '';
}

async function submitBroadcast() {
  if (selectedExtensions.value.length === 0) {
    Swal.fire('Atención', 'Selecciona al menos un destinatario.', 'warning');
    return;
  }
  if (!form.value.title.trim() || !form.value.message.trim()) {
    Swal.fire('Atención', 'Completa el título y el mensaje.', 'warning');
    return;
  }

  const result = await Swal.fire({
    title: 'Confirmar envío',
    text: `Se enviará este aviso a ${selectedExtensions.value.length} usuario(s). Ingresa tu contraseña para confirmar.`,
    icon: 'question',
    input: 'password',
    inputPlaceholder: 'Tu contraseña actual',
    inputAttributes: {
      autocomplete: 'current-password',
      autocapitalize: 'off',
      autocorrect: 'off',
    },
    inputValidator: (value) => (!value || !value.trim() ? 'Ingresa tu contraseña para confirmar.' : null),
    showCancelButton: true,
    confirmButtonColor: '#0284c7',
    cancelButtonColor: '#64748b',
    confirmButtonText: `Publicar (${selectedExtensions.value.length})`,
    cancelButtonText: 'Cancelar',
    reverseButtons: true,
  });

  if (!result.isConfirmed || !result.value) return;

  sending.value = true;
  try {
    const extensionNamesMap = {};
    for (const extItem of extensions.value) {
      if (selectedExtensions.value.includes(extItem.extension)) {
        extensionNamesMap[extItem.extension] = extItem.name || `Usuario ${extItem.extension}`;
      }
    }

    const res = await api.post('/admin/callcenter/send', {
      title: form.value.title.trim(),
      category: form.value.category || 'aviso',
      cta_label: 'Contactar con Agente de Ventas',
      message: form.value.message.trim(),
      extensions: selectedExtensions.value,
      extension_names: extensionNamesMap,
      source_extension: form.value.source_extension,
      image_url: form.value.image_url || null,
      image_path: form.value.image_path || null,
      image_size: form.value.image_size || null,
      image_mime: form.value.image_mime || null,
      image_name: form.value.image_name || null,
      confirm_password: result.value,
    });

    if (res.data?.success) {
      const broadcast = res.data.broadcast || {};
      const sentCount = Number(broadcast.sent_count || 0);
      const failedCount = Number(broadcast.failed_count || 0);

      await Swal.fire({
        icon: sentCount === 0 && failedCount > 0 ? 'error' : (failedCount > 0 ? 'warning' : 'success'),
        title: failedCount > 0 ? 'Envío parcial' : 'Aviso publicado',
        text: res.data.message,
        confirmButtonColor: '#0284c7',
      });

      removeImage();
      form.value.title = '';
      form.value.message = '';
      fetchBroadcasts(1);
    }
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Error al publicar',
      text: err.response?.data?.message || 'No se pudo publicar el aviso.',
    });
  } finally {
    sending.value = false;
  }
}

async function viewDetails(broadcast) {
  try {
    const res = await api.get(`/admin/callcenter/broadcasts/${broadcast.id}`);
    if (res.data?.success) {
      selectedBroadcast.value = res.data.broadcast;
    }
  } catch (err) {
    console.error('Error viewing broadcast:', err);
  }
}

async function retryFailed(broadcast) {
  const result = await Swal.fire({
    title: '¿Reintentar envíos fallidos?',
    text: `Se reintentará el envío a ${broadcast.failed_count} usuario(s).`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#0284c7',
    confirmButtonText: 'Reintentar',
    cancelButtonText: 'Cancelar',
  });

  if (!result.isConfirmed) return;

  try {
    const res = await api.post(`/admin/callcenter/broadcasts/${broadcast.id}/retry-failed`);
    if (res.data?.success) {
      Swal.fire('Listo', res.data.message, 'success');
      fetchBroadcasts(pagination.value.current_page);
    }
  } catch (err) {
    Swal.fire('Error', err.response?.data?.message || 'Error al reintentar.', 'error');
  }
}

function formatDate(dateStr) {
  if (!dateStr) return '-';
  const d = new Date(dateStr);
  return d.toLocaleString('es-BO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

onMounted(() => {
  refreshAll();
});
</script>
