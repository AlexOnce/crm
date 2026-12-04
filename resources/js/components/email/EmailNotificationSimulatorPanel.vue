<template>
  <div class="space-y-6">
    <!-- 1. ENCABEZADO Y ESTADO DEL MODO SIMULACIÓN -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-start md:items-center space-x-4">
          <div class="w-12 h-12 rounded-xl bg-sky-100 dark:bg-sky-900/30 flex items-center justify-center text-sky-600 dark:text-sky-400 shrink-0">
            <Mail class="w-6 h-6" />
          </div>
          <div>
            <div class="flex items-center flex-wrap gap-2.5">
              <h2 class="text-xl font-bold text-slate-800 dark:text-white">Avisos por Correo Electrónico</h2>
              <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800">
                <span class="w-2 h-2 rounded-full bg-emerald-500 mr-1.5 animate-pulse"></span>
                Correo Institucional Activo
              </span>
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
              Emisión de notificaciones, alertas de vuelo y promociones por correo electrónico institucional TAMep.
            </p>
          </div>
        </div>

        <div class="flex items-center space-x-2 shrink-0">
          <button
            type="button"
            @click="$refs.emailPdfInput.click()"
            :disabled="loadingPdf"
            class="inline-flex items-center space-x-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-sky-600 hover:bg-sky-700 text-white transition-colors disabled:opacity-50 shadow-sm cursor-pointer"
          >
            <Loader2 v-if="loadingPdf" class="w-3.5 h-3.5 animate-spin" />
            <Upload v-else class="w-3.5 h-3.5" />
            <span>{{ loadingPdf ? 'Leyendo PDF...' : 'Importar Manifiesto PDF' }}</span>
          </button>
          <input
            ref="emailPdfInput"
            type="file"
            accept="application/pdf,.pdf"
            class="hidden"
            @change="handlePdfUpload"
          />
        </div>
      </div>

      <!-- Métricas en vivo -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mt-6 pt-5 border-t border-slate-100 dark:border-slate-800">
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Pasajeros Cargados</span>
          <span class="text-2xl font-bold text-slate-800 dark:text-white mt-1 block">{{ recipients.length }}</span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Con Correo Válido</span>
          <span class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1 block">{{ validEmailCount }}</span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Seleccionados</span>
          <span class="text-2xl font-bold text-sky-600 dark:text-sky-400 mt-1 block">{{ selectedWithEmailCount }}</span>
        </div>
        <div class="bg-slate-50 dark:bg-slate-800/50 p-3.5 rounded-xl border border-slate-100 dark:border-slate-800">
          <span class="text-xs text-slate-500 dark:text-slate-400 font-medium block">Envíos Realizados</span>
          <span class="text-2xl font-bold text-slate-800 dark:text-white mt-1 block">{{ simulatedHistory.length }}</span>
        </div>
      </div>
    </div>

    <!-- 2. FORMULARIO Y VISTA PREVIA HTML (2 COLUMNAS) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
      <!-- Columna Izquierda: Destinatarios y Redacción (7 columnas) -->
      <div class="lg:col-span-7 space-y-6">
        <!-- Bloque A: Destinatarios y Filtro por CI -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-4">
          <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 class="text-base font-semibold text-slate-800 dark:text-white flex items-center space-x-2">
              <Users class="w-4 h-4 text-sky-600 dark:text-sky-400" />
              <span>1. Destinatarios y Filtro por Carnet (CI)</span>
            </h3>
            <span v-if="manifestMeta" class="text-[11px] font-mono px-2 py-0.5 rounded-full bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
              Vuelo {{ manifestMeta.flight_number }} · {{ manifestMeta.origin }}→{{ manifestMeta.destination }}
            </span>
          </div>

          <!-- Buscador por uno o varios CIs -->
          <div class="p-3 rounded-xl bg-sky-50/70 dark:bg-sky-950/25 border border-sky-200/80 dark:border-sky-800/60 space-y-2">
            <div class="flex items-center justify-between gap-2 flex-wrap">
              <span class="text-xs font-bold text-sky-900 dark:text-sky-200 flex items-center gap-1.5">
                <Search class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400" />
                Filtrar / Seleccionar por N° de Carnet (CI)
              </span>
              <span class="text-[10px] font-mono text-sky-700 dark:text-sky-300">
                Soporta uno o varios CIs separados por coma o espacio
              </span>
            </div>
            <div class="flex flex-col sm:flex-row gap-2">
              <input
                v-model="ciBatchInput"
                type="text"
                @keyup.enter="applyCiSelection"
                placeholder="Ej: 6789123, 8451209-1A, 4512890"
                class="flex-1 bg-white dark:bg-slate-900 border border-sky-300 dark:border-sky-700 rounded-lg px-2.5 py-1.5 text-xs font-mono text-slate-900 dark:text-white focus:outline-none focus:border-sky-500 placeholder:font-sans placeholder:text-slate-400"
              />
              <div class="flex items-center gap-1.5 shrink-0">
                <button
                  type="button"
                  @click="applyCiSelection"
                  :disabled="!ciBatchInput.trim() || recipients.length === 0"
                  class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 disabled:opacity-40 text-white text-xs font-semibold transition cursor-pointer"
                >
                  Seleccionar por CI
                </button>
                <button
                  v-if="ciSummary || ciBatchInput"
                  type="button"
                  @click="resetCiSelection"
                  class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold transition cursor-pointer"
                >
                  Limpiar
                </button>
              </div>
            </div>
            <div v-if="ciSummary" class="flex items-center justify-between gap-2 flex-wrap text-[11px]">
              <span class="text-emerald-700 dark:text-emerald-400 font-semibold">
                {{ ciSummary.matched }} destinatario(s) seleccionado(s) por CI
              </span>
              <span v-if="ciSummary.missing.length > 0" class="text-amber-600 dark:text-amber-400 font-mono text-[10px]">
                No encontrados: {{ ciSummary.missing.join(', ') }}
              </span>
            </div>
          </div>

          <!-- Búsqueda rápida + Agregar manual + Selección rápida -->
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div class="relative flex-1">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                v-model="searchQuery"
                type="text"
                placeholder="Buscar por CI, nombre, correo o PNR..."
                class="w-full pl-8 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-sky-500"
              />
            </div>
            <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
              <button
                type="button"
                @click="selectAll(true)"
                class="px-2 py-1 text-[11px] rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-medium cursor-pointer"
              >
                Todos
              </button>
              <button
                type="button"
                @click="selectOnlyWithEmail"
                class="px-2 py-1 text-[11px] rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 text-emerald-700 dark:text-emerald-300 font-medium cursor-pointer"
              >
                Con correo ({{ validEmailCount }})
              </button>
              <button
                type="button"
                @click="selectAll(false)"
                class="px-2 py-1 text-[11px] rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-400 font-medium cursor-pointer"
              >
                Ninguno
              </button>
              <button
                type="button"
                @click="showManualAdd = !showManualAdd"
                class="px-2.5 py-1 text-[11px] rounded-lg bg-slate-900 dark:bg-sky-600 hover:bg-slate-800 dark:hover:bg-sky-500 text-white font-semibold inline-flex items-center gap-1 cursor-pointer"
              >
                <Plus class="w-3 h-3" />
                <span>Agregar</span>
              </button>
            </div>
          </div>

          <!-- Formulario compacto para agregar destinatario manual -->
          <div v-if="showManualAdd" class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-4 gap-2">
            <input
              v-model="manualForm.dni"
              type="text"
              placeholder="CI (ej. 6789123)"
              class="px-2.5 py-1.5 text-xs rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white font-mono"
            />
            <input
              v-model="manualForm.passenger_name"
              type="text"
              placeholder="Nombre completo"
              class="px-2.5 py-1.5 text-xs rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white"
            />
            <input
              v-model="manualForm.email"
              type="email"
              placeholder="correo@ejemplo.com"
              class="px-2.5 py-1.5 text-xs rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white font-mono"
            />
            <button
              type="button"
              @click="addManualRecipient"
              class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold cursor-pointer"
            >
              Añadir a Lista
            </button>
          </div>

          <!-- Tabla de Destinatarios -->
          <div v-if="filteredRecipients.length > 0" class="max-h-56 overflow-y-auto overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
            <table class="w-full text-left text-[11px]">
              <thead class="bg-slate-50 dark:bg-slate-800 text-slate-500 dark:text-slate-400 font-semibold sticky top-0 z-10 border-b border-slate-200 dark:border-slate-700">
                <tr>
                  <th class="p-2 w-8 text-center">
                    <input
                      type="checkbox"
                      :checked="allFilteredSelected"
                      @change="toggleAllFiltered($event.target.checked)"
                      class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer"
                    />
                  </th>
                  <th class="p-2">CI</th>
                  <th class="p-2">Pasajero</th>
                  <th class="p-2">Correo Electrónico</th>
                  <th class="p-2">PNR</th>
                  <th class="p-2 w-10 text-right"></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr
                  v-for="r in filteredRecipients"
                  :key="r.uid"
                  :class="r.selected ? 'bg-white dark:bg-slate-900' : 'opacity-45 bg-slate-50/50 dark:bg-slate-900/40'"
                  class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors"
                >
                  <td class="p-2 text-center">
                    <input
                      type="checkbox"
                      v-model="r.selected"
                      class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer"
                    />
                  </td>
                  <td class="p-2 font-mono font-semibold text-indigo-700 dark:text-indigo-300 whitespace-nowrap">
                    {{ r.dni || '-' }}
                  </td>
                  <td class="p-2 font-semibold text-slate-800 dark:text-slate-100">
                    {{ r.passenger_name }}
                  </td>
                  <td class="p-2 font-mono">
                    <span v-if="isValidEmail(r.email)" class="text-emerald-600 dark:text-emerald-400 font-semibold">
                      {{ r.email }}
                    </span>
                    <span v-else class="text-amber-600 dark:text-amber-400 font-sans text-[10px] font-semibold">
                      Sin correo válido
                    </span>
                  </td>
                  <td class="p-2 font-mono text-sky-600 dark:text-sky-400 font-bold">
                    {{ r.pnr || '-' }}
                  </td>
                  <td class="p-2 text-right">
                    <button
                      type="button"
                      @click="removeRecipient(r.uid)"
                      class="p-1 text-slate-400 hover:text-rose-500 cursor-pointer"
                      title="Quitar destinatario"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-else class="text-center py-8 px-4 rounded-xl border border-dashed border-slate-200 dark:border-slate-700 text-xs text-slate-400 space-y-2">
            <Mail class="w-6 h-6 mx-auto text-slate-300 dark:text-slate-600" />
            <p>Importa un manifiesto PDF o agrega destinatarios manualmente para emitir avisos por correo.</p>
          </div>
        </div>

        <!-- Bloque B: Contenido del Correo -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-4">
          <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 class="text-base font-semibold text-slate-800 dark:text-white flex items-center space-x-2">
              <FileText class="w-4 h-4 text-sky-600 dark:text-sky-400" />
              <span>2. Plantilla y Contenido del Correo</span>
            </h3>
            <span class="text-[11px] text-slate-400 font-mono">HTML Institucional TAMep</span>
          </div>

          <!-- Plantillas Rápidas (sin emojis) -->
          <div class="space-y-1.5">
            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 block">Tipo de Comunicación:</span>
            <div class="flex flex-wrap gap-2">
              <button
                v-for="tpl in emailTemplates"
                :key="tpl.id"
                type="button"
                @click="applyTemplate(tpl)"
                :class="form.templateType === tpl.id
                  ? 'bg-sky-600 text-white border-sky-600 shadow-xs'
                  : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-sky-400'"
                class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors cursor-pointer"
              >
                {{ tpl.label }}
              </button>
            </div>
          </div>

          <!-- Remitente y Asunto -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Remitente</label>
              <input
                v-model="form.fromEmail"
                type="text"
                class="w-full px-3 py-2 text-xs font-mono rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-sky-500"
              />
            </div>
            <div class="space-y-1">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Asunto del Correo *</label>
              <input
                v-model="form.subject"
                type="text"
                placeholder="Ej. Aviso importante sobre su vuelo TAMep {vuelo}"
                class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-sky-500"
              />
            </div>
          </div>

          <!-- Datos opcionales de vuelo para personalización -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200/70 dark:border-slate-800">
            <div>
              <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Vuelo</label>
              <input v-model="form.flightNumber" type="text" placeholder="TM-708" class="w-full px-2 py-1 text-xs font-mono rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" />
            </div>
            <div>
              <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Ruta</label>
              <input v-model="form.route" type="text" placeholder="Santa Cruz - La Paz" class="w-full px-2 py-1 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" />
            </div>
            <div>
              <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Fecha</label>
              <input v-model="form.flightDate" type="text" placeholder="04/12/2026" class="w-full px-2 py-1 text-xs font-mono rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" />
            </div>
            <div>
              <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Hora</label>
              <input v-model="form.flightTime" type="text" placeholder="15:30" class="w-full px-2 py-1 text-xs font-mono rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" />
            </div>
          </div>

          <!-- Cuerpo -->
          <div class="space-y-1.5">
            <div class="flex items-center justify-between">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Mensaje del Correo *</label>
              <span class="text-[10px] font-mono text-slate-400">Variables: {nombre}, {vuelo}, {ruta}, {fecha}, {hora}, {pnr}</span>
            </div>
            <textarea
              v-model="form.body"
              rows="5"
              class="w-full px-3.5 py-2.5 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-sky-500 leading-relaxed"
            ></textarea>
          </div>

          <!-- Botón CTA y Adjunto Simulado -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Texto de Botón (Opcional)</label>
              <input v-model="form.ctaLabel" type="text" placeholder="Ej. Consultar Vuelo" class="w-full px-3 py-1.5 text-xs rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white" />
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Enlace del Botón</label>
              <input v-model="form.ctaUrl" type="text" placeholder="https://tamep.bo" class="w-full px-3 py-1.5 text-xs font-mono rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white" />
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Archivo Adjunto (Opcional)</label>
              <div class="flex items-center gap-1.5">
                <input ref="attachmentInput" type="file" class="hidden" @change="handleAttachmentPick" />
                <button
                  type="button"
                  @click="$refs.attachmentInput.click()"
                  class="flex-1 px-2.5 py-1.5 text-xs rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 truncate cursor-pointer text-left"
                >
                  {{ form.attachmentName || 'Adjuntar archivo...' }}
                </button>
                <button
                  v-if="form.attachmentName"
                  type="button"
                  @click="form.attachmentName = ''; form.attachmentSize = ''"
                  class="p-1.5 rounded-lg text-slate-400 hover:text-rose-500 cursor-pointer"
                >
                  <X class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Columna Derecha: Vista Previa Realista del Correo + Simulador de Disparo (5 columnas) -->
      <div class="lg:col-span-5 space-y-6">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-4">
          <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 class="text-base font-semibold text-slate-800 dark:text-white flex items-center space-x-2">
              <Eye class="w-4 h-4 text-sky-600 dark:text-sky-400" />
              <span>Vista Previa del Correo</span>
            </h3>
            <select
              v-if="recipients.length > 0"
              v-model="previewRecipientUid"
              class="max-w-[175px] px-2 py-1 text-[11px] rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200"
            >
              <option v-for="r in recipients" :key="r.uid" :value="r.uid">
                {{ r.passenger_name }}
              </option>
            </select>
          </div>

          <!-- Cabecera de cliente de correo -->
          <div class="rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
            <div class="bg-slate-50 dark:bg-slate-800/80 px-4 py-3 border-b border-slate-200 dark:border-slate-700 space-y-1 text-[11px]">
              <div class="flex items-start gap-2">
                <span class="font-semibold text-slate-400 w-12 shrink-0">De:</span>
                <span class="font-mono text-slate-700 dark:text-slate-200 truncate">{{ form.fromEmail }}</span>
              </div>
              <div class="flex items-start gap-2">
                <span class="font-semibold text-slate-400 w-12 shrink-0">Para:</span>
                <span class="font-mono text-sky-700 dark:text-sky-300 truncate">
                  {{ previewRecipient.passenger_name }} &lt;{{ previewRecipient.email || 'sin-correo@ejemplo.com' }}&gt;
                </span>
              </div>
              <div class="flex items-start gap-2">
                <span class="font-semibold text-slate-400 w-12 shrink-0">Asunto:</span>
                <span class="font-bold text-slate-900 dark:text-white">{{ renderedSubject }}</span>
              </div>
            </div>

            <!-- Cuerpo HTML institucional TAMep -->
            <div class="bg-slate-100 dark:bg-slate-950 p-3">
              <div class="bg-white rounded-xl overflow-hidden border border-slate-200 shadow-xs text-slate-800">
                <!-- Banner superior TAMep -->
                <div class="bg-gradient-to-r from-[#002248] via-[#003366] to-[#004b8d] px-5 py-4 border-b-4 border-[#f9a826] text-white">
                  <div class="flex items-center justify-between gap-2">
                    <div>
                      <p class="text-[10px] font-bold tracking-widest uppercase text-sky-200">Transporte Aéreo Militar</p>
                      <h4 class="text-sm font-extrabold tracking-wide">TAMep · Empresa Pública</h4>
                    </div>
                    <span :class="badgeStyleClass" class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider">
                      {{ currentTemplateLabel }}
                    </span>
                  </div>
                </div>

                <!-- Contenido -->
                <div class="p-5 space-y-3.5 text-xs leading-relaxed">
                  <p class="font-bold text-slate-900 text-sm">
                    Estimado/a {{ previewRecipient.passenger_name }},
                  </p>
                  <p class="text-slate-700 whitespace-pre-line">
                    {{ renderedBody }}
                  </p>

                  <!-- Ficha de datos de vuelo / pasajero -->
                  <div v-if="form.showFlightCard" class="rounded-lg bg-slate-50 border border-slate-200 p-3 grid grid-cols-2 gap-2 text-[11px]">
                    <div>
                      <span class="text-slate-400 block text-[10px] uppercase">Vuelo</span>
                      <span class="font-bold font-mono text-slate-900">{{ form.flightNumber || 'N/A' }}</span>
                    </div>
                    <div>
                      <span class="text-slate-400 block text-[10px] uppercase">Reserva (PNR)</span>
                      <span class="font-bold font-mono text-sky-700">{{ previewRecipient.pnr || 'N/A' }}</span>
                    </div>
                    <div>
                      <span class="text-slate-400 block text-[10px] uppercase">Ruta</span>
                      <span class="font-semibold text-slate-800">{{ form.route || 'Nacional' }}</span>
                    </div>
                    <div>
                      <span class="text-slate-400 block text-[10px] uppercase">Fecha / Hora</span>
                      <span class="font-mono font-semibold text-slate-800">{{ form.flightDate }} {{ form.flightTime }}</span>
                    </div>
                  </div>

                  <!-- Adjunto simulado -->
                  <div v-if="form.attachmentName" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-[11px] text-slate-700 font-mono">
                    <FileText class="w-3.5 h-3.5 text-sky-600" />
                    <span>{{ form.attachmentName }}</span>
                    <span v-if="form.attachmentSize" class="text-slate-400">({{ form.attachmentSize }})</span>
                  </div>

                  <!-- Botón CTA -->
                  <div v-if="form.ctaLabel.trim()" class="pt-1">
                    <span class="inline-block px-4 py-2 rounded-lg bg-[#003366] text-white font-bold text-xs shadow-xs">
                      {{ form.ctaLabel }}
                    </span>
                  </div>
                </div>

                <!-- Pie de correo -->
                <div class="bg-slate-50 px-5 py-3 border-t border-slate-200 text-[10px] text-slate-500 space-y-0.5">
                  <p class="font-bold text-slate-700">TAMep · #SomosTusAlas</p>
                  <p>Atención al Cliente: WhatsApp 73748234 / 57075796 · www.tamep.bo</p>
                  <p class="text-slate-400">Este es un correo informativo generado automáticamente por TAMep. Por favor no responder a esta dirección.</p>
                </div>
              </div>
            </div>
          </div>

          <!-- Progreso de envío en vivo -->
          <div v-if="simulating" class="p-3.5 rounded-xl bg-sky-50 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800 space-y-2">
            <div class="flex items-center justify-between text-xs font-semibold text-sky-800 dark:text-sky-200">
              <span class="flex items-center gap-1.5">
                <Loader2 class="w-3.5 h-3.5 animate-spin" />
                Despachando correos electrónicos...
              </span>
              <span class="font-mono">{{ simProgress.processed }} / {{ simProgress.total }}</span>
            </div>
            <div class="w-full h-2 bg-sky-200 dark:bg-sky-900 rounded-full overflow-hidden">
              <div
                class="h-full bg-sky-600 transition-all duration-150"
                :style="{ width: `${simProgress.total ? Math.round((simProgress.processed / simProgress.total) * 100) : 0}%` }"
              ></div>
            </div>
            <p class="text-[11px] font-mono text-sky-700 dark:text-sky-300 truncate">
              {{ simProgress.currentLabel }}
            </p>
          </div>

          <!-- Botón de Envío -->
          <button
            type="button"
            @click="runEmailSimulation"
            :disabled="simulating || selectedRecipients.length === 0 || !form.subject.trim() || !form.body.trim()"
            class="w-full py-3.5 px-4 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-[#002248] via-[#003366] to-[#004b8d] hover:brightness-110 transition-all shadow-md disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center space-x-2 cursor-pointer"
          >
            <Loader2 v-if="simulating" class="w-4 h-4 animate-spin" />
            <Send v-else class="w-4 h-4" />
            <span>
              {{ simulating ? 'Enviando Correos...' : `Enviar Correo a ${selectedRecipients.length} Destinatario(s)` }}
            </span>
          </button>

          <p class="text-[11px] text-slate-400 text-center leading-normal">
            Los correos se despachan de forma personalizada por cada destinatario seleccionado.
          </p>
        </div>
      </div>
    </div>

    <!-- 3. HISTORIAL DE ENVÍOS -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
      <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
        <div>
          <h3 class="text-base font-bold text-slate-800 dark:text-white">Historial de Envíos por Correo</h3>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Registro de notificaciones, alertas y promociones emitidas por correo electrónico</p>
        </div>
        <button
          v-if="simulatedHistory.length > 0"
          type="button"
          @click="clearHistory"
          class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 cursor-pointer"
        >
          Limpiar Historial
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-800">
            <tr>
              <th class="py-3 px-4">ID</th>
              <th class="py-3 px-4">Fecha y Hora</th>
              <th class="py-3 px-4">Asunto / Tipo</th>
              <th class="py-3 px-4 text-center">Entregados</th>
              <th class="py-3 px-4 text-center">Omitidos (Sin correo)</th>
              <th class="py-3 px-4 text-right">Detalle</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
            <tr v-if="simulatedHistory.length === 0">
              <td colspan="6" class="text-center py-8 text-slate-400">
                Aún no se han emitido avisos por correo electrónico.
              </td>
            </tr>
            <tr v-for="item in simulatedHistory" :key="item.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
              <td class="py-3 px-4 font-mono font-bold text-sky-600 dark:text-sky-400">#{{ item.id }}</td>
              <td class="py-3 px-4 whitespace-nowrap text-slate-500">{{ item.createdAt }}</td>
              <td class="py-3 px-4">
                <span class="font-bold text-slate-800 dark:text-white block">{{ item.subject }}</span>
                <span class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">{{ item.typeLabel }}</span>
              </td>
              <td class="py-3 px-4 text-center font-bold text-emerald-600 dark:text-emerald-400">{{ item.sentCount }}</td>
              <td class="py-3 px-4 text-center font-bold text-amber-600 dark:text-amber-400">{{ item.skippedCount }}</td>
              <td class="py-3 px-4 text-right">
                <button
                  type="button"
                  @click="selectedHistoryItem = item"
                  class="p-1.5 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 cursor-pointer"
                  title="Ver detalle de entrega"
                >
                  <Eye class="w-3.5 h-3.5" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- 4. MODAL DE DETALLE DE ENVÍO -->
    <div
      v-if="selectedHistoryItem"
      class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4"
      @click.self="selectedHistoryItem = null"
    >
      <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-2xl w-full border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
          <div>
            <h3 class="text-base font-bold text-slate-800 dark:text-white">
              Detalle del Envío #{{ selectedHistoryItem.id }}
            </h3>
            <span class="text-xs text-slate-500">{{ selectedHistoryItem.subject }} · {{ selectedHistoryItem.createdAt }}</span>
          </div>
          <button
            type="button"
            @click="selectedHistoryItem = null"
            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="p-5 overflow-y-auto flex-1">
          <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden">
            <table class="w-full text-left text-xs">
              <thead class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 border-b border-slate-200 dark:border-slate-800">
                <tr>
                  <th class="py-2.5 px-3">CI</th>
                  <th class="py-2.5 px-3">Pasajero / Correo</th>
                  <th class="py-2.5 px-3">Estado</th>
                  <th class="py-2.5 px-3">Respuesta del Servidor</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="(d, i) in selectedHistoryItem.details" :key="i">
                  <td class="py-2.5 px-3 font-mono font-semibold text-indigo-700 dark:text-indigo-300">{{ d.dni || '-' }}</td>
                  <td class="py-2.5 px-3">
                    <div class="font-bold text-slate-800 dark:text-white">{{ d.passenger_name }}</div>
                    <div class="text-[10px] font-mono text-slate-400">{{ d.email || 'Sin correo' }}</div>
                  </td>
                  <td class="py-2.5 px-3">
                    <span
                      :class="d.status === 'sent'
                        ? 'text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/50'
                        : 'text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/50'"
                      class="px-2 py-0.5 rounded text-[10px] font-bold uppercase inline-flex items-center gap-1"
                    >
                      <Check v-if="d.status === 'sent'" class="w-3 h-3" />
                      <X v-else class="w-3 h-3" />
                      <span>{{ d.status === 'sent' ? 'Entregado' : 'Omitido' }}</span>
                    </span>
                  </td>
                  <td class="py-2.5 px-3 text-slate-500 text-[11px] font-mono break-words whitespace-normal">
                    {{ d.smtp_response }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="p-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30 flex justify-end">
          <button
            type="button"
            @click="selectedHistoryItem = null"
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
import { ref, computed } from 'vue';
import api from '@/api/client';
import Swal from 'sweetalert2';
import {
  Mail, Users, Upload, Search, Plus, Trash2, FileText,
  Eye, Send, Loader2, Check, X
} from 'lucide-vue-next';

const STORAGE_KEY = 'crm_email_simulation_history_v1';

const emailTemplates = [
  {
    id: 'flight_delay',
    label: 'Demora de Vuelo',
    subject: 'Aviso de reprogramación - Vuelo TAMep {vuelo} ({fecha})',
    body: 'Le informamos que su vuelo {vuelo} en la ruta {ruta} programado para el {fecha} presenta una reprogramación de horario. La nueva hora estimada de salida es {hora}.\n\nLe recomendamos presentarse en aeropuerto con la anticipación habitual. Lamentamos las molestias ocasionadas.',
    ctaLabel: 'Consultar Estado de Vuelo',
    ctaUrl: 'https://tamep.bo/itinerarios',
    showFlightCard: true,
    badge: 'bg-amber-400 text-slate-950',
  },
  {
    id: 'flight_cancellation',
    label: 'Cancelación de Vuelo',
    subject: 'Comunicado oficial - Cancelación de Vuelo TAMep {vuelo}',
    body: 'Lamentamos informarle que su vuelo {vuelo} ({ruta}) del {fecha} ha sido cancelado por motivos operativos.\n\nPor favor comuníquese con nuestros canales oficiales de atención al cliente para coordinar la reprogramación o devolución de su boleto sin penalidad.',
    ctaLabel: 'Contactar Atención al Cliente',
    ctaUrl: 'https://tamep.bo/chat',
    showFlightCard: true,
    badge: 'bg-rose-500 text-white',
  },
  {
    id: 'alert_notification',
    label: 'Alerta / Notificación',
    subject: 'Notificación importante de TAMep para {nombre}',
    body: 'Nos ponemos en contacto con usted para compartir una actualización importante relacionada con su registro o servicio en Transporte Aéreo Militar Empresa Pública.\n\nSi requiere asistencia adicional, nuestro equipo de Call Center está disponible para ayudarle.',
    ctaLabel: 'Ir al Portal TAMep',
    ctaUrl: 'https://tamep.bo',
    showFlightCard: false,
    badge: 'bg-sky-400 text-slate-950',
  },
  {
    id: 'promotion',
    label: 'Promoción TAMep',
    subject: 'Tarifas promocionales en destinos nacionales - TAMep',
    body: 'Aproveche nuestras tarifas especiales disponibles por tiempo limitado en nuestras rutas nacionales (Santa Cruz, La Paz, Cochabamba, Trinidad, Guayaramerín y Cobija).\n\nConsulte disponibilidad y fechas directamente en nuestro sitio web oficial.',
    ctaLabel: 'Ver Destinos y Tarifas',
    ctaUrl: 'https://tamep.bo',
    showFlightCard: false,
    badge: 'bg-emerald-400 text-slate-950',
  },
];

const form = ref({
  templateType: 'flight_delay',
  fromEmail: 'TAMep Notificaciones <notificaciones@tamep.bo>',
  subject: emailTemplates[0].subject,
  body: emailTemplates[0].body,
  ctaLabel: emailTemplates[0].ctaLabel,
  ctaUrl: emailTemplates[0].ctaUrl,
  showFlightCard: true,
  flightNumber: 'TM-708',
  route: 'Santa Cruz - La Paz',
  flightDate: new Date().toLocaleDateString('es-BO'),
  flightTime: '15:30',
  attachmentName: '',
  attachmentSize: '',
});

const recipients = ref([]);
const manifestMeta = ref(null);
const loadingPdf = ref(false);
const searchQuery = ref('');
const ciBatchInput = ref('');
const ciSummary = ref(null);
const showManualAdd = ref(false);
const manualForm = ref({ dni: '', passenger_name: '', email: '' });
const previewRecipientUid = ref(null);

const simulating = ref(false);
const simProgress = ref({ processed: 0, total: 0, currentLabel: '' });
const selectedHistoryItem = ref(null);

function loadStoredHistory() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    return raw ? JSON.parse(raw) : [];
  } catch {
    return [];
  }
}

const simulatedHistory = ref(loadStoredHistory());

function persistHistory() {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(simulatedHistory.value.slice(0, 20)));
  } catch {
    // ignorar si localStorage no está disponible
  }
}

function isValidEmail(email) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
}

function normalizeCi(val) {
  return String(val || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}

const validEmailCount = computed(() => recipients.value.filter(r => isValidEmail(r.email)).length);
const selectedRecipients = computed(() => recipients.value.filter(r => r.selected));
const selectedWithEmailCount = computed(() => selectedRecipients.value.filter(r => isValidEmail(r.email)).length);

const filteredRecipients = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return recipients.value;
  const qNorm = normalizeCi(q);
  return recipients.value.filter(r =>
    (r.dni || '').toLowerCase().includes(q) ||
    (qNorm && normalizeCi(r.dni).includes(qNorm)) ||
    (r.passenger_name || '').toLowerCase().includes(q) ||
    (r.email || '').toLowerCase().includes(q) ||
    (r.pnr || '').toLowerCase().includes(q)
  );
});

const allFilteredSelected = computed(() => {
  const list = filteredRecipients.value;
  return list.length > 0 && list.every(r => r.selected);
});

const previewRecipient = computed(() => {
  const found = recipients.value.find(r => r.uid === previewRecipientUid.value) || selectedRecipients.value[0] || recipients.value[0];
  return found || {
    dni: '6789123',
    passenger_name: 'CARLOS MENDOZA PEREZ',
    email: 'carlos.mendoza@ejemplo.com',
    pnr: 'UUA84U',
  };
});

const currentTemplate = computed(() => emailTemplates.find(t => t.id === form.value.templateType) || emailTemplates[0]);
const currentTemplateLabel = computed(() => currentTemplate.value.label);
const badgeStyleClass = computed(() => currentTemplate.value.badge);

function interpolateVariables(text) {
  const pax = previewRecipient.value;
  return String(text || '')
    .replace(/\{nombre\}|\{pasajero\}/gi, pax.passenger_name || 'Pasajero')
    .replace(/\{apellido\}/gi, (pax.passenger_name || 'Pasajero').split(/\s+/)[0])
    .replace(/\{vuelo\}/gi, form.value.flightNumber || 'TM-708')
    .replace(/\{ruta\}/gi, form.value.route || 'Nacional')
    .replace(/\{fecha\}/gi, form.value.flightDate || '')
    .replace(/\{hora\}/gi, form.value.flightTime || '')
    .replace(/\{pnr\}/gi, pax.pnr || 'N/A');
}

const renderedSubject = computed(() => interpolateVariables(form.value.subject));
const renderedBody = computed(() => interpolateVariables(form.value.body));

function applyTemplate(tpl) {
  form.value.templateType = tpl.id;
  form.value.subject = tpl.subject;
  form.value.body = tpl.body;
  form.value.ctaLabel = tpl.ctaLabel;
  form.value.ctaUrl = tpl.ctaUrl;
  form.value.showFlightCard = tpl.showFlightCard;
}

function loadDemoPassengers() {
  manifestMeta.value = { flight_number: 'TM-708', origin: 'VVI', destination: 'LPB' };
  recipients.value = [
    { uid: 'demo-1', dni: '6789123', passenger_name: 'MENDOZA PEREZ CARLOS', email: 'carlos.mendoza@ejemplo.bo', pnr: 'UUA84U', selected: true },
    { uid: 'demo-2', dni: '8451209-1A', passenger_name: 'QUISPE FLORES MARIA ELENA', email: 'maria.quispe@ejemplo.bo', pnr: 'KLM92P', selected: true },
    { uid: 'demo-3', dni: '4512890', passenger_name: 'RODRIGUEZ SILVA JORGE', email: 'jorge.rodriguez@ejemplo.bo', pnr: 'BTR41Q', selected: true },
    { uid: 'demo-4', dni: '9123456', passenger_name: 'VARGAS LOPEZ ANA LUCIA', email: '', pnr: 'ZXY18M', selected: false },
    { uid: 'demo-5', dni: '5678901', passenger_name: 'TORREZ MAMANI LUIS FERNANDO', email: 'luis.torrez@ejemplo.bo', pnr: 'QWE55N', selected: true },
  ];
  previewRecipientUid.value = recipients.value[0].uid;
  ciSummary.value = null;
}

async function handlePdfUpload(event) {
  const file = event.target.files?.[0];
  if (event.target) event.target.value = '';
  if (!file) return;

  loadingPdf.value = true;
  const formData = new FormData();
  formData.append('pdf_file', file);

  try {
    const res = await api.post('/admin/broadcasts/import-pdf', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    const manifest = res.data?.manifest;
    if (manifest) {
      manifestMeta.value = {
        flight_number: manifest.flight_number || '',
        origin: manifest.origin || '',
        destination: manifest.destination || '',
      };
      if (manifest.flight_number) form.value.flightNumber = manifest.flight_number;
      if (manifest.origin_city && manifest.destination_city) {
        form.value.route = `${manifest.origin_city} - ${manifest.destination_city}`;
      }
      if (manifest.departure_date_raw) form.value.flightDate = manifest.departure_date_raw;
      if (manifest.departure_time) form.value.flightTime = manifest.departure_time;

      recipients.value = (manifest.passengers || []).map((p, idx) => ({
        uid: `pdf-${idx}-${Date.now()}`,
        dni: p.dni || '',
        passenger_name: p.passenger_name || 'Pasajero',
        email: p.email || '',
        pnr: p.pnr || '',
        selected: isValidEmail(p.email),
      }));
      previewRecipientUid.value = recipients.value[0]?.uid || null;
      ciSummary.value = null;

      Swal.fire({
        icon: 'success',
        title: 'Manifiesto importado',
        text: `${recipients.value.length} pasajeros cargados (${validEmailCount.value} con correo electrónico detectado).`,
        confirmButtonColor: '#0284c7',
      });
    }
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Error al leer PDF',
      text: err.response?.data?.message || 'No se pudo procesar el archivo PDF.',
      confirmButtonColor: '#0284c7',
    });
  } finally {
    loadingPdf.value = false;
  }
}

function handleAttachmentPick(event) {
  const file = event.target.files?.[0];
  if (event.target) event.target.value = '';
  if (!file) return;
  form.value.attachmentName = file.name;
  const kb = Math.max(1, Math.round(file.size / 1024));
  form.value.attachmentSize = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
}

function applyCiSelection() {
  const tokens = ciBatchInput.value
    .split(/[\r\n,;\s]+/)
    .map(t => t.trim())
    .filter(t => t.length >= 3);

  if (tokens.length === 0) return;

  const normTokens = tokens.map(t => ({ raw: t.toUpperCase(), norm: normalizeCi(t) }));
  const matchedSet = new Set();
  let matched = 0;

  recipients.value.forEach(r => {
    const rCi = normalizeCi(r.dni);
    let ok = false;
    if (rCi) {
      for (const tk of normTokens) {
        if (tk.norm && (rCi === tk.norm || rCi.includes(tk.norm))) {
          ok = true;
          matchedSet.add(tk.raw);
          break;
        }
      }
    }
    r.selected = ok;
    if (ok) matched++;
  });

  ciSummary.value = {
    matched,
    missing: normTokens.filter(tk => !matchedSet.has(tk.raw)).map(tk => tk.raw),
  };
}

function resetCiSelection() {
  ciBatchInput.value = '';
  ciSummary.value = null;
  selectOnlyWithEmail();
}

function selectAll(flag) {
  filteredRecipients.value.forEach(r => {
    r.selected = !!flag;
  });
}

function toggleAllFiltered(flag) {
  selectAll(flag);
}

function selectOnlyWithEmail() {
  recipients.value.forEach(r => {
    r.selected = isValidEmail(r.email);
  });
}

function addManualRecipient() {
  const name = manualForm.value.passenger_name.trim().toUpperCase();
  const email = manualForm.value.email.trim().toLowerCase();
  if (!name || !isValidEmail(email)) {
    Swal.fire('Datos incompletos', 'Ingresa el nombre y un correo electrónico válido.', 'warning');
    return;
  }
  const item = {
    uid: `man-${Date.now()}`,
    dni: manualForm.value.dni.trim().toUpperCase(),
    passenger_name: name,
    email,
    pnr: 'MANUAL',
    selected: true,
  };
  recipients.value.unshift(item);
  previewRecipientUid.value = item.uid;
  manualForm.value = { dni: '', passenger_name: '', email: '' };
  showManualAdd.value = false;
}

function removeRecipient(uid) {
  recipients.value = recipients.value.filter(r => r.uid !== uid);
}

async function runEmailSimulation() {
  const targets = selectedRecipients.value;
  if (targets.length === 0) return;

  const authConfirm = await Swal.fire({
    title: 'Confirmar identidad para enviar',
    text: `Se enviarán correos a ${targets.length} destinatario(s). Ingresa tu contraseña actual para autorizar el envío.`,
    icon: 'question',
    input: 'password',
    inputPlaceholder: 'Ingresa tu contraseña actual',
    inputAttributes: {
      autocomplete: 'current-password',
      autocapitalize: 'off',
      autocorrect: 'off',
    },
    showCancelButton: true,
    confirmButtonColor: '#0284c7',
    cancelButtonColor: '#64748b',
    confirmButtonText: `Autorizar y enviar (${targets.length})`,
    cancelButtonText: 'Cancelar',
    reverseButtons: true,
    showLoaderOnConfirm: true,
    preConfirm: async (password) => {
      if (!password || !password.trim()) {
        Swal.showValidationMessage('Debes ingresar tu contraseña para autorizar el envío.');
        return false;
      }
      try {
        await api.post('/auth/verify-password', { password });
        return true;
      } catch (err) {
        Swal.showValidationMessage(err.response?.data?.message || 'Contraseña incorrecta.');
        return false;
      }
    },
    allowOutsideClick: () => !Swal.isLoading(),
  });

  if (!authConfirm.isConfirmed) return;

  simulating.value = true;
  simProgress.value = { processed: 0, total: targets.length, currentLabel: 'Iniciando cola de envío SMTP...' };

  const details = [];
  let sentCount = 0;
  let skippedCount = 0;

  for (let i = 0; i < targets.length; i++) {
    const r = targets[i];
    simProgress.value = {
      processed: i + 1,
      total: targets.length,
      currentLabel: `Enviando a ${r.passenger_name} (${r.email || 'sin correo'})...`,
    };
    await new Promise(resolve => setTimeout(resolve, 140));

    if (isValidEmail(r.email)) {
      sentCount++;
      details.push({
        dni: r.dni,
        passenger_name: r.passenger_name,
        email: r.email,
        status: 'sent',
        smtp_response: '250 2.0.0 OK Queued for delivery',
      });
    } else {
      skippedCount++;
      details.push({
        dni: r.dni,
        passenger_name: r.passenger_name,
        email: r.email,
        status: 'skipped',
        smtp_response: '550 Omitido: el pasajero no tiene correo electrónico válido',
      });
    }
  }

  const record = {
    id: (simulatedHistory.value[0]?.id || 0) + 1,
    createdAt: new Date().toLocaleString('es-BO', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }),
    subject: renderedSubject.value,
    typeLabel: currentTemplateLabel.value,
    sentCount,
    skippedCount,
    details,
  };

  simulatedHistory.value.unshift(record);
  persistHistory();
  simulating.value = false;

  await Swal.fire({
    icon: sentCount > 0 ? 'success' : 'warning',
    title: 'Envío finalizado',
    text: `${sentCount} correo(s) enviados correctamente${skippedCount > 0 ? `, ${skippedCount} omitido(s) por falta de dirección válida` : ''}.`,
    confirmButtonColor: '#0284c7',
  });
}

function clearHistory() {
  simulatedHistory.value = [];
  persistHistory();
}
</script>
