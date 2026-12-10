<template>
  <div class="space-y-6">
    <!-- 1. HEADER DE ESTADO Y MÉTRICAS DE CONEXIÓN A ISSABEL -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-start md:items-center space-x-4">
          <div class="w-12 h-12 rounded-xl bg-purple-100 dark:bg-purple-900/30 flex items-center justify-center text-purple-600 dark:text-purple-400 shrink-0">
            <Headphones class="w-6 h-6" />
          </div>
          <div>
            <div class="flex items-center flex-wrap gap-2">
              <h2 class="text-xl font-bold text-slate-800 dark:text-white">Avisos App Móvil TAMep</h2>
              <span
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800"
                title="Los avisos se publican directamente desde el hosting en la pestaña Avisos de la App Móvil"
              >
                <span class="w-2 h-2 rounded-full mr-1.5 bg-emerald-500 animate-pulse"></span>
                Hosting Activo
              </span>
              <span
                :class="serverStatus.fcm_configured
                  ? 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800'
                  : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'"
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                :title="serverStatus.fcm_configured ? 'Firebase Push v1 activo para alertas en tiempo real' : 'Sube storage/app/firebase/service-account.json para activar alertas Push FCM v1'"
              >
                {{ serverStatus.fcm_configured ? `Push FCM Activo (${pushReadyCount})` : `Push FCM Pendiente (${pushReadyCount} disp.)` }}
              </span>
              <button
                type="button"
                @click="showConnectionDetails"
                :class="serverStatus.connected 
                  ? 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-700' 
                  : 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border-amber-200 dark:border-amber-800 hover:bg-amber-100 cursor-pointer'"
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border transition-all"
                :title="serverStatus.connected ? 'Directorio Issabel conectado (Voz / SIP)' : 'Issabel no responde (los avisos siguen operando desde el hosting)'"
              >
                <span 
                  :class="serverStatus.connected ? 'bg-emerald-500' : 'bg-amber-500'" 
                  class="w-1.5 h-1.5 rounded-full mr-1.5"
                ></span>
                {{ serverStatus.connected ? 'Issabel Voz: OK' : 'Issabel Voz: Offline' }}
              </button>
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
              Canal principal: <span class="font-semibold text-purple-600 dark:text-purple-400">Bandeja Avisos (Hosting CRM) + Push FCM</span> •
              Directorio vinculado: <span class="font-mono">{{ extensions.length }} usuarios</span> ({{ serverStatus.ci_linked_count || 0 }} con CI)
            </p>
          </div>
        </div>

        <!-- Botones de Acción Rápida -->
        <div class="flex items-center space-x-2 shrink-0">
          <button
            @click="fetchServerStatus(true)"
            :disabled="loadingStatus"
            class="inline-flex items-center space-x-1.5 px-3 py-2 text-xs font-medium rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition-colors disabled:opacity-50"
            title="Verificar conexión con Asterisk y mostrar diagnóstico"
          >
            <RefreshCw :class="{ 'animate-spin': loadingStatus }" class="w-3.5 h-3.5" />
            <span>Verificar Conexión</span>
          </button>

          <button
            @click="fetchExtensions"
            :disabled="loadingExtensions"
            class="inline-flex items-center space-x-1.5 px-3 py-2 text-xs font-medium rounded-xl bg-purple-600 hover:bg-purple-700 text-white transition-colors disabled:opacity-50 shadow-sm"
          >
            <Users :class="{ 'animate-spin': loadingExtensions }" class="w-3.5 h-3.5" />
            <span>Refrescar Usuarios</span>
          </button>
        </div>
      </div>

      <!-- Métricas rápidas de usuarios -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mt-6 pt-5 border-t border-slate-100 dark:border-slate-800">
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Pasajeros / Corporativos</span>
          <span class="text-2xl font-bold text-slate-800 dark:text-white mt-1 block">
            {{ passengerCount }} <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">/ {{ corporateCount }} corp.</span>
          </span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Con Push FCM / Online</span>
          <span class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1 block">
            {{ pushReadyCount }} <span class="text-xs font-normal text-slate-400">/ {{ onlineExtensionsCount }} SIP</span>
          </span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Seleccionados</span>
          <span class="text-2xl font-bold text-purple-600 dark:text-purple-400 mt-1 block">{{ selectedExtensions.length }}</span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Avisos Publicados</span>
          <span class="text-2xl font-bold text-slate-800 dark:text-white mt-1 block">{{ pagination.total || broadcasts.length }}</span>
        </div>
      </div>
    </div>

    <!-- 2. FORMULARIO PRINCIPAL DE EMISIÓN (2 COLUMNAS) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
      <!-- Columna Izquierda: Redacción & Destinatarios (7 columnas) -->
      <div class="lg:col-span-7 space-y-6">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-5">
          <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 class="text-base font-semibold text-slate-800 dark:text-white flex items-center space-x-2">
              <Send class="w-4 h-4 text-purple-600 dark:text-purple-400" />
              <span>Nuevo Aviso / Promoción</span>
            </h3>
            <span class="text-xs text-slate-500 dark:text-slate-400">
              Destino: <span class="font-bold text-purple-600 dark:text-purple-400">Pestaña Avisos (App)</span>
            </span>
          </div>

          <!-- Título y Categoría -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2 space-y-1.5">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Título del Aviso <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.title"
                type="text"
                placeholder="Ej. Promoción Especial en Vuelos Nacionales"
                class="w-full px-3.5 py-2 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition-all"
              />
            </div>
            <div class="space-y-1.5">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Categoría
              </label>
              <select
                v-model="form.category"
                class="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition-all"
              >
                <option value="aviso">Aviso General</option>
                <option value="promocion">Promoción</option>
                <option value="alerta">Alerta Operativa</option>
                <option value="vuelo">Estado de Vuelo</option>
              </select>
            </div>
          </div>

          <!-- Plantillas Rápidas -->
          <div class="space-y-1.5">
            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 block">Plantillas Rápidas:</span>
            <div class="flex flex-wrap gap-2">
              <button
                v-for="(tpl, idx) in quickTemplates"
                :key="idx"
                type="button"
                @click="applyTemplate(tpl)"
                class="px-2.5 py-1 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-purple-50 hover:border-purple-300 dark:hover:bg-purple-950/40 text-slate-700 dark:text-slate-300 transition-colors"
              >
                {{ tpl.label }}
              </button>
            </div>
          </div>

          <!-- Contenido del Aviso -->
          <div class="space-y-1.5">
            <div class="flex items-center justify-between">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Contenido del Aviso <span class="text-rose-500">*</span>
              </label>
              <span class="text-xs text-slate-400">{{ form.message.length }} / 2000 caracteres</span>
            </div>
            <textarea
              v-model="form.message"
              rows="4"
              placeholder="Escribe el contenido de la alerta, promoción o aviso que verán los usuarios en la pestaña Avisos..."
              class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent transition-all"
            ></textarea>
          </div>

          <!-- Botón de acción al final del aviso -->
          <div class="space-y-1.5">
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Botón de contacto al final del aviso
            </label>
            <input
              v-model="form.cta_label"
              type="text"
              maxlength="80"
              placeholder="Contactar con Agente de Ventas"
              class="w-full px-3.5 py-2 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
            />
          </div>

          <!-- Adjuntar Imagen -->
          <div class="space-y-2">
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Adjuntar Imagen (Opcional)
            </label>
            <div
              v-if="!form.image_url"
              class="border-2 border-dashed border-slate-300 dark:border-slate-700 hover:border-purple-400 rounded-xl p-4 text-center transition-colors cursor-pointer bg-slate-50/50 dark:bg-slate-800/30"
              @click="$refs.fileInput.click()"
            >
              <input
                ref="fileInput"
                type="file"
                accept="image/*"
                class="hidden"
                @change="handleFileUpload"
              />
              <div class="flex flex-col items-center justify-center space-y-1.5">
                <Upload :class="{ 'animate-bounce': uploadingImage }" class="w-6 h-6 text-slate-400" />
                <span class="text-xs font-medium text-slate-600 dark:text-slate-300">
                  {{ uploadingImage ? 'Subiendo imagen...' : 'Haz clic para seleccionar o arrastra una imagen (JPG, PNG, WEBP)' }}
                </span>
                <span class="text-[11px] text-slate-400">Máximo 10 MB • Alojada en el hosting para carga rápida en la App</span>
              </div>
            </div>

            <!-- Miniatura de Imagen Adjunta -->
            <div v-else class="relative rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 p-2 bg-slate-50 dark:bg-slate-800 flex items-center justify-between">
              <div class="flex items-center space-x-3 truncate">
                <img :src="imagePreviewUrl" alt="Adjunto" class="w-12 h-12 rounded-lg object-cover border border-slate-200 dark:border-slate-700" />
                <div class="truncate">
                  <span class="text-xs font-medium text-slate-800 dark:text-slate-200 block truncate">Imagen adjunta lista</span>
                  <a :href="form.image_url" target="_blank" class="text-[11px] text-purple-600 hover:underline flex items-center space-x-1">
                    <span>Ver original</span>
                    <ExternalLink class="w-3 h-3" />
                  </a>
                </div>
              </div>
              <button
                @click="removeImage"
                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors"
                title="Quitar imagen"
              >
                <Trash2 class="w-4 h-4" />
              </button>
            </div>
          </div>

          <!-- Selector de Destinatarios Clasificados (Pasajeros vs Corporativos) -->
          <div class="space-y-3 pt-3 border-t border-slate-100 dark:border-slate-800">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                  Usuarios Destino <span class="text-rose-500">*</span>
                </label>
                <span class="text-xs text-slate-500">
                  {{ selectedExtensions.length }} seleccionados • Mostrando {{ filteredExtensions.length }} en vista actual
                </span>
              </div>

              <!-- Botones de Selección Rápida -->
              <div class="flex items-center flex-wrap gap-1.5 shrink-0">
                <button
                  type="button"
                  @click="selectAllExtensions"
                  class="px-2 py-1 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-medium"
                >
                  Seleccionar visibles ({{ filteredExtensions.length }})
                </button>
                <button
                  type="button"
                  @click="selectPushExtensions"
                  class="px-2 py-1 text-xs rounded-lg border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 hover:bg-sky-100 text-sky-700 dark:text-sky-300 font-medium"
                >
                  Con Push
                </button>
                <button
                  type="button"
                  @click="clearSelectedExtensions"
                  class="px-2 py-1 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-400 font-medium"
                >
                  Limpiar
                </button>
              </div>
            </div>

            <!-- Pestañas de Clasificación: Pasajeros (2000-8999) vs Corporativos (1000-1999) -->
            <div class="flex items-center gap-1.5 p-1 rounded-xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700">
              <button
                type="button"
                @click="setAudienceFilter('passenger')"
                :class="audienceFilter === 'passenger'
                  ? 'bg-purple-600 text-white shadow-sm'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-slate-700/60'"
                class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all cursor-pointer"
              >
                Pasajeros ({{ passengerCount }})
              </button>
              <button
                type="button"
                @click="setAudienceFilter('corporate')"
                :class="audienceFilter === 'corporate'
                  ? 'bg-emerald-600 text-white shadow-sm'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-slate-700/60'"
                class="flex-1 py-1.5 px-3 rounded-lg text-xs font-bold transition-all cursor-pointer"
              >
                Corporativos ({{ corporateCount }})
              </button>
              <button
                type="button"
                @click="setAudienceFilter('all')"
                :class="audienceFilter === 'all'
                  ? 'bg-slate-700 text-white shadow-sm'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-slate-700/60'"
                class="py-1.5 px-3 rounded-lg text-xs font-bold transition-all cursor-pointer"
              >
                Todos ({{ extensions.length }})
              </button>
            </div>

            <!-- Filtro desde PDF (mismo formato que Avisos SMS) por N° de Carnet (CI) -->
            <div class="p-3 rounded-xl bg-purple-50/70 dark:bg-purple-950/25 border border-purple-200/80 dark:border-purple-800/60 space-y-2">
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="min-w-0">
                  <span class="text-xs font-bold text-purple-900 dark:text-purple-200 flex items-center gap-1.5">
                    <FileText class="w-3.5 h-3.5 text-purple-600 dark:text-purple-400 shrink-0" />
                    <span>Filtrar destinatarios por PDF (N° de Carnet / CI)</span>
                  </span>
                  <p class="text-[11px] text-purple-700/80 dark:text-purple-300/80 mt-0.5">
                    Sube el mismo PDF de manifiesto que en Avisos SMS para cruzar los carnets (CI) y seleccionar automáticamente a los usuarios registrados.
                  </p>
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
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-700 text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50 shadow-xs"
                  >
                    <Loader2 v-if="loadingPdfFilter" class="w-3.5 h-3.5 animate-spin" />
                    <Upload v-else class="w-3.5 h-3.5" />
                    <span>{{ loadingPdfFilter ? 'Procesando PDF...' : (pdfFilterState ? 'Cambiar PDF' : 'Subir PDF') }}</span>
                  </button>
                  <button
                    v-if="pdfFilterState"
                    type="button"
                    @click="clearPdfCiFilter"
                    class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold transition cursor-pointer"
                  >
                    Quitar PDF
                  </button>
                </div>
              </div>

              <!-- Resumen del cruce PDF -> Usuarios Issabel -->
              <div v-if="pdfFilterState" class="pt-2 border-t border-purple-200/70 dark:border-purple-800/50 space-y-1 text-[11px]">
                <div class="flex items-center justify-between flex-wrap gap-2">
                  <span class="font-semibold text-slate-700 dark:text-slate-200">
                    {{ pdfFilterState.fileName }}
                    <span v-if="pdfFilterState.flightNumber" class="font-mono text-purple-700 dark:text-purple-300">
                      (Vuelo {{ pdfFilterState.flightNumber }})
                    </span>
                    • {{ pdfFilterState.totalCis }} CI(s) extraídos
                  </span>
                  <span
                    :class="pdfFilterState.matchedCount > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'"
                    class="font-bold"
                  >
                    {{ pdfFilterState.matchedCount }} usuario(s) encontrado(s) y seleccionado(s)
                  </span>
                </div>
                <div v-if="pdfFilterState.missingCis.length > 0" class="text-[10px] text-slate-500 dark:text-slate-400">
                  {{ pdfFilterState.missingCis.length }} CI(s) del PDF no coinciden con usuarios registrados en Issabel.
                </div>
              </div>
            </div>

            <!-- Filtro rápido de búsqueda por N° de carnet (CI) o nombre de usuario -->
            <div class="relative">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                v-model="extensionSearch"
                type="text"
                placeholder="Buscar por N° de carnet (CI), nombre de usuario o extensión..."
                class="w-full pl-8 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-purple-500"
              />
            </div>

            <!-- Grid de Usuarios -->
            <div v-if="filteredExtensions.length > 0" class="max-h-64 overflow-y-auto pr-1 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 bg-slate-50/50 dark:bg-slate-900/50">
              <label
                v-for="ext in filteredExtensions"
                :key="ext.extension"
                :class="selectedExtensions.includes(ext.extension)
                  ? 'border-purple-500 bg-purple-50/50 dark:bg-purple-950/30 dark:border-purple-500'
                  : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-800'"
                class="flex items-center space-x-2.5 p-2.5 rounded-lg border cursor-pointer hover:border-purple-300 dark:hover:border-purple-600 transition-all select-none"
                :title="`${ext.name || 'Usuario Ext. ' + ext.extension}${ext.ci ? ' • CI: ' + ext.ci : ''} • Ext ${ext.extension} • ${ext.online ? 'Online' : 'Offline'}`"
              >
                <input
                  type="checkbox"
                  :value="ext.extension"
                  v-model="selectedExtensions"
                  class="rounded text-purple-600 focus:ring-purple-500 border-slate-300 dark:border-slate-600 w-3.5 h-3.5 shrink-0"
                />
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                      <span
                        :class="ext.online ? 'bg-emerald-500' : 'bg-slate-400'"
                        class="w-2 h-2 rounded-full shrink-0"
                        :title="ext.online ? 'Online' : 'Offline'"
                      ></span>
                      <span class="text-xs font-bold text-slate-800 dark:text-white truncate">
                        {{ ext.name || `Usuario Ext. ${ext.extension}` }}
                      </span>
                    </div>
                    <button
                      type="button"
                      @click.stop.prevent="editUserCi(ext)"
                      class="p-1 rounded text-slate-400 hover:text-purple-600 hover:bg-purple-50 dark:hover:bg-purple-950/40 transition shrink-0 cursor-pointer"
                      title="Asignar o editar N° de carnet (CI)"
                    >
                      <Edit3 class="w-3 h-3" />
                    </button>
                  </div>
                  <div class="flex items-center gap-1.5 mt-0.5 text-[10px] font-mono flex-wrap">
                    <span
                      v-if="ext.ci"
                      class="px-1.5 py-0.2 rounded bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 font-bold"
                    >
                      CI: {{ ext.ci }}
                    </span>
                    <span class="px-1.5 py-0.2 rounded bg-slate-100 dark:bg-slate-700/70 text-slate-600 dark:text-slate-300 font-semibold">
                      Ext {{ ext.extension }}
                    </span>
                    <span
                      :class="isCorporateUser(ext)
                        ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300'
                        : 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300'"
                      class="px-1.5 py-0.2 rounded font-sans font-bold"
                      :title="ext.email || (isCorporateUser(ext) ? 'Personal Corporativo' : 'Pasajero')"
                    >
                      {{ isCorporateUser(ext) ? 'Corporativo' : 'Pasajero' }}
                    </span>
                    <span
                      v-if="ext.has_push"
                      class="px-1.5 py-0.2 rounded bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 font-sans font-bold"
                      title="Dispositivo con token Push FCM registrado"
                    >
                      Push
                    </span>
                    <span :class="ext.online ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 italic'">
                      {{ ext.online ? 'Activo' : 'Inactivo' }}
                    </span>
                  </div>
                </div>
              </label>
            </div>
            <div v-else class="text-center py-6 text-xs text-slate-400 border border-dashed border-slate-200 dark:border-slate-800 rounded-xl">
              {{ loadingExtensions ? 'Consultando usuarios en Issabel...' : 'No se encontraron usuarios registrados.' }}
            </div>
          </div>
        </div>
      </div>

      <!-- Columna Derecha: Previsualización en Vivo y Disparo (5 columnas) -->
      <div class="lg:col-span-5 space-y-6">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-5">
          <h3 class="text-base font-semibold text-slate-800 dark:text-white flex items-center space-x-2 pb-3 border-b border-slate-100 dark:border-slate-800">
            <Eye class="w-4 h-4 text-purple-600 dark:text-purple-400" />
            <span>Vista Previa en App Móvil (Avisos)</span>
          </h3>

          <!-- Mockup Visual de Tarjeta en Pestaña Avisos de la App -->
          <div class="bg-slate-950 rounded-3xl p-4 border-4 border-slate-800 shadow-xl text-slate-100 space-y-3 font-sans">
            <!-- Barra superior de la App -->
            <div class="flex items-center justify-between pb-2 border-b border-slate-800 text-[11px] text-slate-400">
              <span class="flex items-center space-x-1.5 font-semibold text-slate-200">
                <span class="w-2 h-2 rounded-full bg-purple-400"></span>
                <span>TAMep • Avisos</span>
              </span>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-purple-500/20 text-purple-300 border border-purple-500/30">
                {{ categoryLabel(form.category) }}
              </span>
            </div>

            <!-- Tarjeta del Aviso -->
            <div class="bg-slate-900 rounded-2xl overflow-hidden border border-slate-800">
              <!-- Imagen destacada -->
              <div v-if="form.image_url || form.local_preview" class="bg-black/40 border-b border-slate-800">
                <img :src="imagePreviewUrl" alt="Imagen del aviso" class="w-full max-h-44 object-cover" />
              </div>

              <div class="p-3.5 space-y-2.5">
                <div class="flex items-center justify-between text-[10px] text-slate-400">
                  <span class="font-semibold text-purple-300 uppercase tracking-wider">{{ categoryLabel(form.category) }}</span>
                  <span>Ahora</span>
                </div>

                <h4 class="text-sm font-bold text-white leading-snug">
                  {{ form.title || 'Título del Aviso o Promoción' }}
                </h4>

                <p class="text-xs text-slate-300 whitespace-pre-line leading-relaxed">
                  {{ form.message || 'El contenido que redactes aparecerá en la pestaña Avisos de la aplicación móvil junto con la imagen y el botón para iniciar conversación con un agente de ventas.' }}
                </p>

                <!-- Botón CTA al final del aviso -->
                <div class="pt-2 border-t border-slate-800">
                  <div class="w-full py-2 px-3 rounded-xl bg-gradient-to-r from-sky-600 to-indigo-600 text-white text-xs font-bold text-center shadow-sm">
                    {{ form.cta_label || 'Contactar con Agente de Ventas' }}
                  </div>
                </div>
              </div>
            </div>

            <!-- Resumen de Destinatarios -->
            <div class="flex items-center justify-between text-[11px] text-slate-400 pt-1">
              <span>Destinatarios seleccionados:</span>
              <span class="font-bold text-white">{{ selectedExtensions.length }} usuario(s)</span>
            </div>
          </div>

          <!-- Botón Principal de Envío -->
          <button
            @click="submitBroadcast"
            :disabled="sending || selectedExtensions.length === 0 || !form.title.trim() || !form.message.trim()"
            class="w-full py-3.5 px-4 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-700 hover:to-indigo-700 transition-all shadow-md hover:shadow-lg disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center space-x-2"
          >
            <Loader2 v-if="sending" class="w-4 h-4 animate-spin" />
            <Send v-else class="w-4 h-4" />
            <span>{{ sending ? 'Publicando Aviso...' : `Publicar Aviso a ${selectedExtensions.length} Usuario(s)` }}</span>
          </button>

          <p class="text-[11px] text-slate-400 text-center leading-normal">
            El aviso se publica en el hosting para todos los destinatarios (estén conectados o no) y envía notificación Push FCM en tiempo real.
          </p>
        </div>
      </div>
    </div>

    <!-- 3. TABLA DE HISTORIAL DE COMUNICADOS EMITIDOS -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
      <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h3 class="text-base font-bold text-slate-800 dark:text-white">Historial de Comunicados Call Center</h3>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Registro de todas las emisiones enviadas a las extensiones</p>
        </div>
        <button
          @click="fetchBroadcasts(1)"
          :disabled="loadingHistory"
          class="inline-flex items-center space-x-1 px-3 py-1.5 text-xs font-medium rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 self-start sm:self-auto"
        >
          <RefreshCw :class="{ 'animate-spin': loadingHistory }" class="w-3.5 h-3.5" />
          <span>Actualizar Historial</span>
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-800">
            <tr>
              <th class="py-3 px-4">ID</th>
              <th class="py-3 px-4">Fecha y Hora</th>
              <th class="py-3 px-4">Título / Remitente</th>
              <th class="py-3 px-4">Mensaje</th>
              <th class="py-3 px-4 text-center">Adjunto</th>
              <th class="py-3 px-4 text-center">Entrega</th>
              <th class="py-3 px-4 text-center">Estado</th>
              <th class="py-3 px-4 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
            <tr v-if="loadingHistory && broadcasts.length === 0">
              <td colspan="8" class="text-center py-8 text-slate-400">
                <Loader2 class="w-5 h-5 animate-spin mx-auto mb-2" />
                Cargando historial...
              </td>
            </tr>
            <tr v-else-if="broadcasts.length === 0">
              <td colspan="8" class="text-center py-8 text-slate-400">
                No se han emitido comunicados aún.
              </td>
            </tr>
            <tr
              v-for="b in broadcasts"
              :key="b.id"
              class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors"
            >
              <td class="py-3 px-4 font-mono font-medium">#{{ b.id }}</td>
              <td class="py-3 px-4 whitespace-nowrap text-slate-500">
                {{ formatDate(b.created_at) }}
              </td>
              <td class="py-3 px-4">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span class="font-bold text-slate-800 dark:text-white">{{ b.title }}</span>
                  <span
                    v-if="b.category"
                    class="px-1.5 py-0.2 rounded text-[10px] font-semibold bg-purple-50 dark:bg-purple-950/50 text-purple-700 dark:text-purple-300"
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
                <span class="text-[11px] text-slate-400">
                  {{ b.read_count !== undefined ? `Leídos: ${b.read_count} • Chats iniciados: ${b.chat_started_count || 0}` : `De Ext: ${b.source_extension}` }}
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
                  class="inline-flex items-center space-x-1 text-purple-600 hover:text-purple-700 text-xs font-semibold"
                >
                  <Upload class="w-3.5 h-3.5" />
                  <span>Ver Foto</span>
                </a>
                <span v-else class="text-slate-400">-</span>
              </td>
              <td class="py-3 px-4 text-center whitespace-nowrap">
                <span class="font-bold text-emerald-600 dark:text-emerald-400">{{ b.sent_count }}</span>
                <span class="text-slate-400"> / {{ b.total_extensions }}</span>
                <span v-if="b.failed_count > 0" class="text-rose-500 font-bold ml-1">({{ b.failed_count }} fallos)</span>
              </td>
              <td class="py-3 px-4 text-center">
                <span
                  :class="{
                    'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400': b.status === 'completed',
                    'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400': b.status === 'partial',
                    'bg-rose-100 text-rose-700 dark:bg-rose-950/50 dark:text-rose-400': b.status === 'failed',
                  }"
                  class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider"
                >
                  {{ b.status === 'completed' ? 'Completado' : b.status === 'partial' ? 'Parcial' : 'Fallido' }}
                </span>
              </td>
              <td class="py-3 px-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center space-x-1.5">
                  <button
                    @click="viewDetails(b)"
                    class="p-1.5 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 transition-colors"
                    title="Ver detalles por extensión"
                  >
                    <Eye class="w-3.5 h-3.5" />
                  </button>
                  <button
                    v-if="b.failed_count > 0"
                    @click="retryFailed(b)"
                    class="p-1.5 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/30 hover:bg-amber-100 text-amber-600 dark:text-amber-400 transition-colors"
                    title="Reintentar extensiones fallidas"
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
        <div class="flex items-center space-x-1">
          <button
            :disabled="pagination.current_page <= 1"
            @click="fetchBroadcasts(pagination.current_page - 1)"
            class="px-2.5 py-1 rounded border border-slate-200 dark:border-slate-700 disabled:opacity-40"
          >
            Anterior
          </button>
          <button
            :disabled="pagination.current_page >= pagination.last_page"
            @click="fetchBroadcasts(pagination.current_page + 1)"
            class="px-2.5 py-1 rounded border border-slate-200 dark:border-slate-700 disabled:opacity-40"
          >
            Siguiente
          </button>
        </div>
      </div>
    </div>

    <!-- 4. MODAL DE DETALLES DEL COMUNICADO -->
    <div
      v-if="selectedBroadcast"
      class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-2xl w-full border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
        <!-- Cabecera del Modal -->
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
          <div>
            <h3 class="text-base font-bold text-slate-800 dark:text-white">
              Detalle del Comunicado #{{ selectedBroadcast.id }}
            </h3>
            <span class="text-xs text-slate-500">{{ selectedBroadcast.title }} • De: Ext {{ selectedBroadcast.source_extension }}</span>
          </div>
          <button
            @click="selectedBroadcast = null"
            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-800"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Contenido Scrollable -->
        <div class="p-5 space-y-4 overflow-y-auto flex-1">
          <!-- Mensaje -->
          <div class="bg-slate-50 dark:bg-slate-800/60 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
            <span class="text-xs font-semibold text-slate-500 block mb-1">Mensaje Emitido:</span>
            <p class="text-xs text-slate-800 dark:text-slate-200 whitespace-pre-line leading-relaxed">{{ selectedBroadcast.message }}</p>
            <div v-if="selectedBroadcast.image_url" class="mt-3">
              <a :href="selectedBroadcast.image_url" target="_blank" class="text-xs text-purple-600 hover:underline flex items-center space-x-1 font-semibold">
                <Upload class="w-3.5 h-3.5" />
                <span>Ver Imagen Adjunta</span>
              </a>
            </div>
          </div>

          <!-- Tabla de Extensiones -->
          <div>
            <h4 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2">
              Estado por Extensión ({{ selectedBroadcast.recipients?.length || 0 }})
            </h4>
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden">
              <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 border-b border-slate-200 dark:border-slate-800">
                  <tr>
                    <th class="py-2.5 px-3">Usuario</th>
                    <th class="py-2.5 px-3">Estado</th>
                    <th class="py-2.5 px-3">Interacción App</th>
                    <th class="py-2.5 px-3">Detalle de Entrega</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                  <tr v-for="r in selectedBroadcast.recipients" :key="r.id">
                    <td class="py-2.5 px-3">
                      <div class="font-bold text-slate-800 dark:text-white">{{ r.extension_name || `Usuario Ext. ${r.extension}` }}</div>
                      <div class="text-[10px] font-mono text-slate-400">Ext {{ r.extension }}</div>
                    </td>
                    <td class="py-2.5 px-3">
                      <span
                        :class="r.status === 'sent'
                          ? 'text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/50'
                          : 'text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/50'"
                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase inline-flex items-center space-x-1"
                      >
                        <Check v-if="r.status === 'sent'" class="w-3 h-3 mr-0.5" />
                        <X v-else class="w-3 h-3 mr-0.5" />
                        <span>{{ r.status === 'sent' ? 'Publicado' : 'Fallido' }}</span>
                      </span>
                    </td>
                    <td class="py-2.5 px-3 whitespace-nowrap">
                      <div class="flex flex-col gap-0.5 text-[10px]">
                        <span :class="r.read_at ? 'text-emerald-600 dark:text-emerald-400 font-semibold' : 'text-slate-400'">
                          {{ r.read_at ? 'Leído' : 'Sin leer' }}
                        </span>
                        <span v-if="r.chat_started_at" class="text-purple-600 dark:text-purple-400 font-bold">
                          Inició Chat Ventas
                        </span>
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

        <!-- Footer Modal -->
        <div class="p-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30 flex justify-end">
          <button
            @click="selectedBroadcast = null"
            class="px-4 py-2 text-xs font-semibold rounded-xl bg-slate-200 dark:bg-slate-700 text-slate-800 dark:text-white hover:bg-slate-300 dark:hover:bg-slate-600 transition-colors"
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
  Headphones, Users, Send, Upload, RefreshCw, Eye, Search,
  Trash2, ExternalLink, Loader2, Check, X, RotateCcw, FileText, Edit3
} from 'lucide-vue-next';

// 1. Estado del Servidor Issabel
const serverStatus = ref({
  connected: false,
  host: '186.121.251.146',
  port: 5038,
  source_extension: '1',
  sip_driver: 'sip',
  banner: '',
  message: '',
  error_type: null,
  diagnostic: null,
  fcm_configured: false,
  push_ready_count: 0,
  ci_linked_count: 0,
});
const loadingStatus = ref(false);

// 2. Extensiones / Usuarios
const extensions = ref([]);
const loadingExtensions = ref(false);
const selectedExtensions = ref([]);
const extensionSearch = ref('');
const audienceFilter = ref('passenger'); // 'passenger' | 'corporate' | 'all'
const loadingPdfFilter = ref(false);
const pdfFilterState = ref(null);

// 3. Formulario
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

function categoryLabel(cat) {
  const map = {
    aviso: 'Aviso',
    promocion: 'Promoción',
    alerta: 'Alerta',
    vuelo: 'Vuelo',
  };
  return map[cat] || 'Aviso';
}

function audienceLabel(aud) {
  const map = {
    passenger: 'Pasajeros',
    corporate: 'Corporativos',
    mixed: 'Mixto',
  };
  return map[aud] || 'Pasajeros';
}

const imagePreviewUrl = computed(() => {
  if (form.value.local_preview) return form.value.local_preview;
  if (form.value.image_path) return `/storage/${form.value.image_path}`;
  return form.value.image_url;
});
const uploadingImage = ref(false);
const sending = ref(false);

// 4. Historial
const broadcasts = ref([]);
const loadingHistory = ref(false);
const selectedBroadcast = ref(null);
const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
});

// Plantillas Rápidas
const quickTemplates = [
  {
    label: 'Promoción TAMep',
    category: 'promocion',
    title: 'Promoción Especial TAMep',
    message: 'Aprovecha nuestras tarifas promocionales en vuelos nacionales. Consulta destinos, fechas y disponibilidad directamente con un agente de ventas.',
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
    label: 'Nuevo Destino / Ruta',
    category: 'promocion',
    title: 'Nuevos Itinerarios Disponibles',
    message: 'Ya puedes consultar y reservar tus pasajes en nuestras rutas habilitadas de la semana. Escribe a un agente de ventas para cotizar tu viaje.',
  },
  {
    label: 'Notificación General',
    category: 'aviso',
    title: 'Notificación Oficial TAMep',
    message: 'Estimado usuario, le comunicamos una actualización importante respecto a su servicio con TAMep. Ante cualquier consulta estamos a su disposición.',
  },
];

// Computed
const onlineExtensionsCount = computed(() => {
  return extensions.value.filter(e => e.online).length;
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

const passengerCount = computed(() => {
  return extensions.value.filter(e => !isCorporateUser(e)).length;
});

const corporateCount = computed(() => {
  return extensions.value.filter(e => isCorporateUser(e)).length;
});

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
  if (event.target) {
    event.target.value = '';
  }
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
        pdfCis.push({ raw: rawCi, norm: normCi, name: (pax.passenger_name || '').toLowerCase() });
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

      let matched = false;
      for (const item of pdfCis) {
        if (
          (extCiNorm && (extCiNorm === item.norm || extCiNorm.includes(item.norm))) ||
          (extNumNorm.length >= 5 && extNumNorm === item.norm) ||
          (extNameNorm && extNameNorm.includes(item.norm))
        ) {
          matched = true;
          matchedCiNorms.add(item.norm);
          break;
        }
      }

      if (matched) {
        matchedExtensions.push(ext.extension);
      }
    }

    const missingCis = pdfCis.filter(item => !matchedCiNorms.has(item.norm)).map(item => item.raw);

    pdfFilterState.value = {
      fileName: file.name,
      flightNumber: manifest?.flight_number || '',
      totalCis: pdfCis.length,
      matchedCount: matchedExtensions.length,
      missingCis,
      matchedExtensionsSet: matchedExtensions.length > 0 ? new Set(matchedExtensions) : null,
    };

    selectedExtensions.value = matchedExtensions;

    Swal.fire({
      icon: matchedExtensions.length > 0 ? 'success' : 'info',
      title: matchedExtensions.length > 0 ? 'Usuarios filtrados por CI' : 'Sin coincidencias en Issabel',
      text: matchedExtensions.length > 0
        ? `Se encontraron y seleccionaron ${matchedExtensions.length} usuario(s) registrados que coinciden con los ${pdfCis.length} carnets (CI) del PDF.`
        : `Se extrajeron ${pdfCis.length} carnets (CI) del PDF, pero ninguno coincide con los carnets registrados actualmente en Issabel.`,
      confirmButtonColor: '#7c3aed',
    });
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Error procesando PDF',
      text: err.response?.data?.message || 'No se pudo leer el archivo PDF.',
      confirmButtonColor: '#7c3aed',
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
        <p class="text-xs text-slate-600">Usuario: <strong>${ext.name || 'Ext ' + ext.extension}</strong> (Ext ${ext.extension})</p>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">N° de Carnet (CI)</label>
          <input id="swal-user-ci" type="text" value="${ext.ci || ''}" placeholder="Ej: 6789123 o 6789123-1A" class="swal2-input !m-0 !w-full !text-sm" />
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Tipo de usuario</label>
          <select id="swal-user-type" class="swal2-select !m-0 !w-full !text-sm">
            <option value="passenger" ${currentType === 'passenger' ? 'selected' : ''}>Pasajero (Comercial)</option>
            <option value="corporate" ${currentType === 'corporate' ? 'selected' : ''}>Personal Corporativo</option>
          </select>
        </div>
      </div>
    `,
    showCancelButton: true,
    confirmButtonColor: '#7c3aed',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Guardar cambios',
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
        text: `${ext.name || 'Ext ' + ext.extension} clasificado como ${ext.user_type === 'corporate' ? 'Corporativo' : 'Pasajero'}${ext.ci ? ` (CI: ${ext.ci})` : ''}.`,
        timer: 1800,
        showConfirmButton: false,
      });
    }
  } catch (err) {
    Swal.fire('Error', err.response?.data?.message || 'No se pudo actualizar el usuario.', 'error');
  }
}

// Métodos de Selección (respetan el filtro por PDF o búsqueda por CI/nombre si está activo)
function selectAllExtensions() {
  selectedExtensions.value = filteredExtensions.value.map(e => e.extension);
}

function selectPushExtensions() {
  selectedExtensions.value = filteredExtensions.value.filter(e => e.has_push).map(e => e.extension);
}

function selectOnlineExtensions() {
  selectedExtensions.value = filteredExtensions.value.filter(e => e.online).map(e => e.extension);
}

function clearSelectedExtensions() {
  selectedExtensions.value = [];
}

function applyTemplate(tpl) {
  form.value.title = tpl.title;
  form.value.message = tpl.message;
  if (tpl.category) {
    form.value.category = tpl.category;
  }
}

// Carga de Datos y Diagnóstico de Conexión
async function fetchServerStatus(manual = false) {
  loadingStatus.value = true;
  try {
    const res = await api.get('/admin/callcenter/status');
    if (res.data?.success) {
      serverStatus.value = {
        connected: !!res.data.connected,
        host: res.data.host || '186.121.251.146',
        port: res.data.port || 5038,
        source_extension: res.data.source_extension || '1',
        sip_driver: res.data.sip_driver || 'sip',
        banner: res.data.banner || '',
        message: res.data.message || '',
        error_type: res.data.error_type || null,
        diagnostic: res.data.diagnostic || null,
        fcm_configured: !!res.data.fcm_configured,
        push_ready_count: Number(res.data.push_ready_count || 0),
        ci_linked_count: Number(res.data.ci_linked_count || 0),
      };
      form.value.source_extension = res.data.source_extension || '1';

      // Impresión de Diagnóstico detallado en Consola del Navegador
      console.groupCollapsed(
        `%c[CALL CENTER PBX] ${res.data.connected ? '🟢 CONECTADO' : '🔴 ERROR DE CONEXIÓN'} (${res.data.host}:${res.data.port})`,
        res.data.connected 
          ? 'background:#059669;color:#fff;font-weight:bold;padding:3px 8px;border-radius:4px;' 
          : 'background:#dc2626;color:#fff;font-weight:bold;padding:3px 8px;border-radius:4px;'
      );
      console.log('📡 Servidor Host:', res.data.host);
      console.log('🔌 Puerto AMI:', res.data.port);
      console.log('🎙️ Driver SIP:', res.data.sip_driver);
      console.log('💬 Mensaje:', res.data.message);
      if (res.data.banner) {
        console.log('🏷️ Banner Asterisk:', res.data.banner);
      }
      if (!res.data.connected) {
        console.warn('⚠️ Tipo de Error:', res.data.error_type || 'DESCONOCIDO');
        console.error('🚨 DIAGNÓSTICO Y SOLUCIÓN:', res.data.diagnostic || res.data.message);
        if (Number(res.data.port) === 443) {
          console.info('💡 RECOMENDACIÓN PUERTO 443: Sube el archivo public/issabel/ami_bridge.php a /var/www/html/ami_bridge.php en tu servidor Issabel (186.121.251.146).');
        } else {
          console.info('💡 RECOMENDACIÓN: Si tu hosting bloquea el puerto 5038, usa ISSABEL_AMI_PORT=443 y sube public/issabel/ami_bridge.php a /var/www/html/ami_bridge.php en Issabel.');
        }
      }
      console.groupEnd();

      if (manual) {
        showConnectionDetails();
      }
    }
  } catch (err) {
    serverStatus.value.connected = false;
    serverStatus.value.message = err.response?.data?.message || err.message;
    console.error('%c[CALL CENTER PBX] Fallo en la petición HTTP del endpoint /status:', 'background:#b91c1c;color:#fff;padding:2px 6px;border-radius:4px;', err);
    if (manual) {
      Swal.fire({
        icon: 'error',
        title: 'Error de Red / Endpoint',
        text: 'No se pudo consultar el estado del servidor Call Center: ' + (err.response?.data?.message || err.message),
        confirmButtonColor: '#7c3aed',
      });
    }
  } finally {
    loadingStatus.value = false;
  }
}

function showConnectionDetails() {
  if (serverStatus.value.connected) {
    Swal.fire({
      icon: 'success',
      title: '¡Conexión Exitosa!',
      html: `
        <div class="text-left space-y-2 text-sm text-slate-700 dark:text-slate-300">
          <p>Conectado satisfactoriamente con el servidor Issabel PBX.</p>
          <div class="bg-slate-100 dark:bg-slate-800 p-3 rounded-xl font-mono text-xs space-y-1">
            <p><b>Host:</b> ${serverStatus.value.host}:${serverStatus.value.port}</p>
            <p><b>Driver:</b> ${serverStatus.value.sip_driver}</p>
            <p><b>Banner:</b> <span class="text-emerald-600">${serverStatus.value.banner || 'Asterisk Call Manager'}</span></p>
          </div>
        </div>
      `,
      confirmButtonColor: '#7c3aed',
    });
  } else {
    Swal.fire({
      icon: 'error',
      title: 'Fallo de Conexión con Issabel PBX',
      html: `
        <div class="text-left space-y-3 text-sm text-slate-700 dark:text-slate-300">
          <div class="bg-rose-50 dark:bg-rose-950/40 p-3 rounded-xl border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300">
            <p class="font-bold text-xs uppercase text-rose-600 dark:text-rose-400">Error: ${serverStatus.value.error_type || 'Fallo de Conexión'}</p>
            <p class="mt-1 font-mono text-xs">${serverStatus.value.message || 'No se pudo conectar a Asterisk AMI.'}</p>
          </div>
          <div class="bg-amber-50 dark:bg-amber-950/40 p-3.5 rounded-xl border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-xs leading-relaxed">
            <p class="font-bold mb-1">Diagnóstico y solución:</p>
            <p>${serverStatus.value.diagnostic || 'Revisa la consola del navegador (tecla F12) para ver los registros técnicos completos.'}</p>
          </div>
          <div class="bg-slate-50 dark:bg-slate-800/60 p-2.5 rounded-xl font-mono text-xs text-slate-500">
            Host configurado: <b>${serverStatus.value.host}:${serverStatus.value.port}</b>
          </div>
        </div>
      `,
      confirmButtonText: 'Entendido',
      confirmButtonColor: '#7c3aed',
    });
  }
}

async function fetchExtensions() {
  loadingExtensions.value = true;
  try {
    const res = await api.get('/admin/callcenter/extensions');
    if (res.data?.success) {
      extensions.value = res.data.extensions || [];
      console.log(`%c[CALL CENTER EXTENSIONES] ${extensions.value.length} extensiones cargadas (${onlineExtensionsCount.value} online)`, 'color:#059669;font-weight:bold;');
      // Preseleccionar únicamente los usuarios visibles de la pestaña activa (Pasajeros por defecto)
      if (selectedExtensions.value.length === 0) {
        const visibleWithPush = filteredExtensions.value.filter(e => e.has_push);
        if (visibleWithPush.length > 0) {
          selectedExtensions.value = visibleWithPush.map(e => e.extension);
        } else if (filteredExtensions.value.length > 0) {
          selectAllExtensions();
        }
      }
    }
  } catch (err) {
    console.error('%c[CALL CENTER EXTENSIONES] Error al consultar extensiones SIP desde Issabel:', 'background:#dc2626;color:#fff;padding:2px 6px;border-radius:4px;', err.response?.data?.message || err.message);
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
  } catch (err) {
    console.error('Error fetching broadcasts:', err);
  } finally {
    loadingHistory.value = false;
  }
}

// Manejo de Imágenes
async function handleFileUpload(e) {
  const file = e.target.files?.[0];
  if (!file) return;

  // Previsualización local inmediata que nunca falla en el navegador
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
      form.value.rcs_xml = res.data.rcs_xml || '';
    }
  } catch (err) {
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
  form.value.rcs_xml = '';
}

// Envío de Comunicado
async function submitBroadcast() {
  if (selectedExtensions.value.length === 0) {
    Swal.fire('Atención', 'Debes seleccionar al menos una extensión destino.', 'warning');
    return;
  }
  if (!form.value.title.trim() || !form.value.message.trim()) {
    Swal.fire('Atención', 'Completa el título y el mensaje del comunicado.', 'warning');
    return;
  }

  const result = await Swal.fire({
    title: 'Confirmar identidad para publicar',
    text: `Se publicará el aviso a ${selectedExtensions.value.length} usuario(s) en la pestaña Avisos/Anuncios de la App Móvil. Ingresa tu contraseña para autorizar el envío.`,
    icon: 'question',
    input: 'password',
    inputPlaceholder: 'Ingresa tu contraseña actual',
    inputAttributes: {
      autocomplete: 'current-password',
      autocapitalize: 'off',
      autocorrect: 'off',
    },
    inputValidator: (value) => {
      if (!value || !value.trim()) {
        return 'Debes ingresar tu contraseña para autorizar el envío.';
      }
      return null;
    },
    showCancelButton: true,
    confirmButtonColor: '#7c3aed',
    cancelButtonColor: '#64748b',
    confirmButtonText: `Autorizar y publicar (${selectedExtensions.value.length})`,
    cancelButtonText: 'Cancelar',
    reverseButtons: true,
  });

  if (!result.isConfirmed || !result.value) return;

  sending.value = true;
  try {
    const extensionNamesMap = {};
    for (const extItem of extensions.value) {
      if (selectedExtensions.value.includes(extItem.extension)) {
        extensionNamesMap[extItem.extension] = extItem.name || `Usuario Ext. ${extItem.extension}`;
      }
    }

    const res = await api.post('/admin/callcenter/send', {
      title: form.value.title.trim(),
      category: form.value.category || 'aviso',
      cta_label: (form.value.cta_label || 'Contactar con Agente de Ventas').trim(),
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
      const firstError = broadcast.recipients?.find(r => r.status === 'failed')?.response_message || '';

      if (sentCount === 0 && failedCount > 0) {
        await Swal.fire({
          icon: 'error',
          title: 'No se pudo entregar el comunicado',
          text: firstError ? `${res.data.message} Motivo: ${firstError}` : res.data.message,
          confirmButtonColor: '#7c3aed',
        });
      } else if (failedCount > 0) {
        await Swal.fire({
          icon: 'warning',
          title: 'Comunicado entregado parcialmente',
          text: res.data.message,
          confirmButtonColor: '#7c3aed',
        });
      } else {
        await Swal.fire({
          icon: 'success',
          title: 'Aviso publicado correctamente',
          text: res.data.message,
          confirmButtonColor: '#7c3aed',
        });
      }

      // Limpiar formulario excepto remitente
      if (form.value.local_preview) {
        URL.revokeObjectURL(form.value.local_preview);
      }
      form.value.local_preview = '';
      form.value.title = '';
      form.value.message = '';
      form.value.image_url = '';
      form.value.image_path = '';
      form.value.image_size = 0;
      form.value.image_mime = '';
      form.value.image_name = '';
      form.value.rcs_xml = '';

      fetchBroadcasts(1);
    }
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Error de emisión',
      text: err.response?.data?.message || 'Ocurrió un error al despachar por Asterisk AMI.',
    });
  } finally {
    sending.value = false;
  }
}

// Ver Detalle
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

// Reintentar Fallidos
async function retryFailed(broadcast) {
  const result = await Swal.fire({
    title: '¿Reintentar extensiones fallidas?',
    text: `Se volverá a intentar el envío a las ${broadcast.failed_count} extensiones que no recibieron el mensaje.`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#7c3aed',
    confirmButtonText: 'Sí, reintentar ahora',
    cancelButtonText: 'Cancelar',
  });

  if (!result.isConfirmed) return;

  try {
    const res = await api.post(`/admin/callcenter/broadcasts/${broadcast.id}/retry-failed`);
    if (res.data?.success) {
      Swal.fire('Reintento Exitoso', res.data.message, 'success');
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
  fetchServerStatus();
  fetchExtensions();
  fetchBroadcasts(1);
});
</script>
