<template>
  <div id="app">
    <header>
      <h1>📄 Анализатор резюме</h1>
      <p>Загрузите резюме и вакансию для анализа</p>
    </header>

    <main>
      <div class="input-section">
        <div class="resume-input">
          <h2>Резюме</h2>
          <textarea
            v-model="resumeText"
            placeholder="Вставьте текст резюме или загрузите файл..."
            rows="15"
          ></textarea>
          <input 
            type="file" 
            @change="handleFileUpload" 
            accept=".txt,.pdf,.doc,.docx"
            ref="fileInput"
          />
        </div>

        <div class="vacancy-input">
          <h2>Вакансия</h2>
          <textarea
            v-model="vacancyText"
            placeholder="Вставьте текст вакансии (для оценки соответствия)..."
            rows="10"
          ></textarea>
        </div>
      </div>

      <div class="actions">
        <button 
          @click="analyzeResume" 
          :disabled="loading || !resumeText"
          class="primary"
        >
          <span v-if="loading">⏳ Анализ...</span>
          <span v-else>🚀 Получить результат</span>
        </button>
        <button @click="clearAll" :disabled="loading">🗑️ Очистить</button>
      </div>

      <div v-if="error" class="error">
        ❌ {{ error }}
      </div>

      <!-- Извлечённые данные -->
      <div v-if="extractedData" class="results">
        <h2>📊 Извлечённые данные</h2>
        <div class="fields-container">
          <div v-for="(value, key) in flattenObject(extractedData.fields || extractedData)" :key="key" class="field-row">
            <span class="field-key">{{ formatKey(key) }}:</span>
            <span class="field-value">{{ formatValue(value) }}</span>
          </div>
        </div>
        <div class="meta-info">
          <small>Найдено полей: {{ extractedData.count || Object.keys(extractedData.fields || extractedData).length }}</small>
        </div>
      </div>

      <!-- Оценка соответствия -->
      <div v-if="matchResult" class="results match">
        <h2>🎯 Оценка соответствия вакансии</h2>
        
        <div class="score-container">
          <div class="score-circle">
            <span class="score-value">{{ matchResult.match_result?.score || matchResult.score || 0 }}</span>
            <span class="score-max">/10</span>
          </div>
        </div>

        <div class="match-details">
          <div class="field-row">
            <span class="field-key">Резюме:</span>
            <span class="field-value">{{ matchResult.match_result?.summary || matchResult.summary || '—' }}</span>
          </div>
        </div>

        <!-- Детализация оценки -->
        <div v-if="matchResult.match_result?.breakdown || matchResult.breakdown" class="breakdown">
          <h3>Детализация оценки</h3>
          <div class="field-row" v-for="(score, category) in (matchResult.match_result?.breakdown || matchResult.breakdown)" :key="category">
            <span class="field-key">{{ formatKey(category) }}:</span>
            <span class="field-value">{{ score }} / {{ getMaxScore(category) }}</span>
          </div>
        </div>

        <!-- Недостающие навыки -->
        <div v-if="matchResult.match_result?.missing_skills?.length || matchResult.missing_skills?.length" class="missing-skills">
          <h3>⚠️ Не хватает навыков</h3>
          <div class="skills-list">
            <span v-for="skill in (matchResult.match_result?.missing_skills || matchResult.missing_skills)" :key="skill" class="skill-tag missing">
              {{ skill }}
            </span>
          </div>
        </div>

        <!-- Сильные стороны -->
        <div v-if="matchResult.match_result?.strengths?.length || matchResult.strengths?.length" class="strengths">
          <h3>✅ Сильные стороны</h3>
          <div class="skills-list">
            <span v-for="strength in (matchResult.match_result?.strengths || matchResult.strengths)" :key="strength" class="skill-tag strength">
              {{ strength }}
            </span>
          </div>
        </div>
      </div>
    </main>
  </div>
</template>

<script>
import { ref } from 'vue'

export default {
  name: 'App',
  setup() {
    const resumeText = ref('')
    const vacancyText = ref('')
    const loading = ref(false)
    const error = ref(null)
    const extractedData = ref(null)
    const matchResult = ref(null)
    const fileInput = ref(null)

    const handleFileUpload = async (event) => {
      const file = event.target.files[0]
      if (!file) return

      try {
        const text = await file.text()
        resumeText.value = text
      } catch (err) {
        error.value = 'Ошибка чтения файла: ' + err.message
      }
    }

    const analyzeResume = async () => {
      if (!resumeText.value) {
        error.value = 'Введите текст резюме'
        return
      }

      loading.value = true
      error.value = null
      extractedData.value = null
      matchResult.value = null

      try {
        const requestData = {
          content: resumeText.value,
          vacancy: vacancyText.value || ''
        }

        console.log('📤 Отправка запроса...')

        const response = await fetch('/api/analyze.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(requestData)
        })

        if (!response.ok) {
          const errorText = await response.text()
          throw new Error(`HTTP ${response.status}: ${errorText}`)
        }

        const result = await response.json()
        console.log('✅ Ответ получен:', result)

        if (!result.isloaded) {
          throw new Error(result.message || 'Неизвестная ошибка')
        }

        extractedData.value = result.data
        matchResult.value = result.data?.match || null // <= match внутри data!

      } catch (err) {
        error.value = err.message
        console.error('❌ Ошибка:', err)
      } finally {
        loading.value = false
      }
    }

    const clearAll = () => {
      resumeText.value = ''
      vacancyText.value = ''
      extractedData.value = null
      matchResult.value = null
      error.value = null
      if (fileInput.value) {
        fileInput.value.value = ''
      }
    }

    // Форматирование ключа (фио_студента → Фио студента)
    const formatKey = (key) => {
      return key
        .replace(/_/g, ' ')
        .replace(/^\w/, (c) => c.toUpperCase())
        .replace(/[а-яё]/i, (c) => c.toLowerCase())
        .replace(/\s\w/g, (c) => c.toUpperCase())
    }

    // Форматирование значения
    const formatValue = (value) => {
      if (value === null || value === undefined || value === '') {
        return '—'
      }
      
      if (Array.isArray(value)) {
        if (value.length === 0) return '—'
        if (typeof value[0] === 'object') {
          return `[${value.length} элементов]`
        }
        return value.join(', ')
      }
      
      if (typeof value === 'object') {
        return ''
      }
      
      if (typeof value === 'boolean') {
        return value ? 'Да' : 'Нет'
      }
      
      return String(value)
    }

    // ========== ВОТ ЭТО БЫЛО ПРОПУЩЕНО ==========
    const flattenObject = (obj, prefix = '') => {
      const result = {}
      
      const flatten = (o, pre) => {
        if (o === null || o === undefined) return
        
        if (Array.isArray(o)) {
          o.forEach((item, index) => {
            if (typeof item === 'object' && item !== null) {
              flatten(item, `${pre}[${index}]`)
            } else {
              result[`${pre}[${index}]`] = item
            }
          })
          return
        }
        
        Object.entries(o).forEach(([key, value]) => {
          const newKey = pre ? `${pre}.${key}` : key
          
          if (value && typeof value === 'object') {
            flatten(value, newKey)
          } else {
            result[newKey] = value
          }
        })
      }
      
      flatten(obj, prefix)
      return result
    }

    // Максимальный балл для категории
    const getMaxScore = (category) => {
      const maxScores = {
        experience: 3,
        skills: 3,
        education: 2,
        additional: 2
      }
      return maxScores[category] || '?'
    }

    return {
      resumeText,
      vacancyText,
      loading,
      error,
      extractedData,
      matchResult,
      fileInput,
      handleFileUpload,
      analyzeResume,
      clearAll,
      formatKey,
      formatValue,
      flattenObject,  // ← УБЕДИТЕСЬ, ЧТО ЭТО ЕСТЬ В return
      getMaxScore
    }
  }
}
</script>