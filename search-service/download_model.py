"""Run explicitly once to download model files; requires internet."""
from sentence_transformers import SentenceTransformer
from app import MODEL_NAME, MODEL_PATH

if __name__ == "__main__":
    model = SentenceTransformer(MODEL_NAME, device="cpu")
    model.save(MODEL_PATH)
    print(f"Saved {MODEL_NAME} to {MODEL_PATH}")
