from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware
from routes.forecast import router as forecast_router

app = FastAPI(title="148 Mini Mart - AI Forecast Service", version="1.0.0")

app.add_middleware(CORSMiddleware, allow_origins=["*"], allow_credentials=True, allow_methods=["*"], allow_headers=["*"])

app.include_router(forecast_router, prefix="")

@app.get("/health")
def health_check():
    return {"status": "ok", "service": "ai-forecast"}
