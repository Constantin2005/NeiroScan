// frontend/src/services/api.js
const API_BASE = '/api'

export async function extractData(content) {
  const response = await fetch(`${API_BASE}/extract.php`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ content })
  })
  
  if (!response.ok) {
    throw new Error(`HTTP error! status: ${response.status}`)
  }
  
  return response.json()
}

export async function matchWithVacancy(resumeText, vacancyText) {
  const response = await fetch(`${API_BASE}/match.php`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ 
      resume_text: resumeText, 
      vacancy_text: vacancyText 
    })
  })
  
  if (!response.ok) {
    throw new Error(`HTTP error! status: ${response.status}`)
  }
  
  return response.json()
}

export async function checkHealth() {
  const response = await fetch(`${API_BASE}/health.php`)
  return response.json()
}