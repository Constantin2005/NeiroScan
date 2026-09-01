from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
import uvicorn
import json
import re
from typing import Dict, Any, Optional
import ollama


# ==================== Модель запроса ====================
class MessageRequest(BaseModel):
    content: str
    vacancy_text: Optional[str] = None


# ==================== Класс экстрактора ====================
class SmartExtractor:
    MODEL = "llama3.2:3b"
    
    EXTRACTION_PROMPT = """Твоя задача — найти СУТЬ, а не копировать "воду".

{text}

ПРАВИЛА:
1. Извлекай только КЛЮЧЕВУЮ информацию.
2. Обобщай длинные описания до 3-5 слов.
3. Убирай вводные слова, повторы, лишние детали.

ПРИМЕРЫ ОБОБЩЕНИЯ:
Было: "01.2020 – наст. время - Team Lead, ООО «ТехноСофт», Разработка ПО, г. Москва"
Стало: "Team Lead, ООО «ТехноСофт» (2020 – н.в.)"

Найди все поля и верни ТОЛЬКО JSON."""

    def __init__(self, ollama_host: Optional[str] = None):
        if ollama_host:
            self.client = ollama.Client(host=ollama_host)
        else:
            self.client = ollama.Client()
        print(f"[OK] Подключение к Ollama. Модель: {self.MODEL}")

    def _clean_json_response(self, response_text: str) -> str:
        json_match = re.search(r'```(?:json)?\s*(\{.*?\})\s*```', response_text, re.DOTALL)
        if json_match:
            return json_match.group(1)
        start_idx = response_text.find('{')
        end_idx = response_text.rfind('}')
        if start_idx != -1 and end_idx != -1 and end_idx > start_idx:
            return response_text[start_idx:end_idx + 1]
        return response_text.strip()

    def extract_dynamic(self, text: str) -> Dict[str, str]:
        if not text.strip():
            print("  [WARN] Пустой текст для анализа.")
            return {}

        print(f"  [OK] Текст для анализа: {len(text)} символов")
        prompt = self.EXTRACTION_PROMPT.format(text=text)
        print("  [2/2] Динамическое извлечение полей...")

        try:
            response = self.client.generate(
                model=self.MODEL,
                prompt=prompt,
                format="json",
                options={
                    "temperature": 0.0,
                    "num_predict": 2048,
                    "num_ctx": 8192,
                    "num_batch": 512,
                    "num_thread": 10,
                    "use_mmap": True
                },
                keep_alive="30s"
            )

            raw_response = response['response']
            cleaned_json = self._clean_json_response(raw_response)

            try:
                result = json.loads(cleaned_json)
                print(f"  [OK] Найдено полей: {len(result)}")
                return result
            except json.JSONDecodeError as e:
                print(f"  [WARN] Ошибка парсинга JSON: {e}")
                return {"error": "JSON parsing failed", "raw_response": raw_response}

        except Exception as e:
            print(f"  [ERROR] Ошибка извлечения: {e}")
            return {"error": str(e)}

    def match_resume(self, resume_text: str, vacancy_text: str) -> Dict[str, Any]:
        """Оценка соответствия резюме вакансии"""
        prompt = f"""Оцени соответствие кандидата вакансии от 0 до 10. Учитывать необходимо все поля, и их соответсвие данной провессии. Например, в вакансии может быть указан тип работы, например: офисная, удалённая, командировочная. это тоже надо учитывать.

Кандидат: {resume_text}
Вакансия: {vacancy_text}

Верни JSON: {{"score": 7.5, "summary": "..."}}"""

        try:
            response = self.client.generate(
                model=self.MODEL,
                prompt=prompt,
                format="json",
                options={
                    "temperature": 0.0,
                    "num_predict": 512,
                    "num_ctx": 4096,
                    "num_thread": 10,
                    "use_mmap": True
                },
                keep_alive="30s"
            )
            cleaned = self._clean_json_response(response['response'])
            return json.loads(cleaned)
        except Exception as e:
            print(f"  [ERROR] Ошибка оценки: {e}")
            return {"error": str(e)}


# ==================== FastAPI Application ====================
app = FastAPI()

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)

extractor: Optional[SmartExtractor] = None


@app.on_event("startup")
async def startup_event():
    global extractor
    try:
        extractor = SmartExtractor()
        print("✅ Модель загружена")
    except Exception as e:
        print(f"❌ Ошибка загрузки модели: {e}")
        extractor = None


@app.post("/message/")
async def process_message(request: MessageRequest):
    if extractor is None:
        return {"status": "error", "message": "Модель не загружена"}

    try:
        # Шаг 1: Извлечение данных
        extracted_data = extractor.extract_dynamic(request.content)

        result = {
            "status": "success",
            "count": len(extracted_data) if isinstance(extracted_data, dict) else 0,
            "fields": extracted_data
        }

        # Шаг 2: Оценка соответствия (если есть вакансия)
        if request.vacancy_text:
            print("  [Оценка] Сравнение с вакансией...")
            match_result = extractor.match_resume(request.content, request.vacancy_text)
            result["match"] = {
                "status": "success",
                "match_result": match_result
            }

        return result

    except Exception as e:
        return {"status": "error", "message": str(e)}


@app.get("/health/")
async def health_check():
    return {"status": "ok", "model_loaded": extractor is not None}


if __name__ == "__main__":
    uvicorn.run(app, host="0.0.0.0", port=12345)