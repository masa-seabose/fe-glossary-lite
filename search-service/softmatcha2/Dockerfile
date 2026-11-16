FROM rust:1.91-slim-bookworm AS rust
FROM python:3.12-slim-bookworm
COPY --from=rust /usr/local/cargo /usr/local/cargo
COPY --from=rust /usr/local/rustup /usr/local/rustup
ENV PATH="/usr/local/cargo/bin:${PATH}" CARGO_HOME=/usr/local/cargo RUSTUP_HOME=/usr/local/rustup \
    PYTHONUNBUFFERED=1 NUMBA_NUM_THREADS=2 OMP_NUM_THREADS=2 TOKENIZERS_PARALLELISM=false
RUN apt-get update && apt-get install -y --no-install-recommends build-essential git pkg-config ca-certificates && rm -rf /var/lib/apt/lists/*
ARG SOFTMATCHA_REV=b37e104741465a31425db5f07202d8065af7d571
RUN git clone https://github.com/softmatcha/softmatcha2.git /opt/softmatcha2 \
    && git -C /opt/softmatcha2 checkout --detach ${SOFTMATCHA_REV}
COPY patch_upstream.py /tmp/patch_upstream.py
RUN python /tmp/patch_upstream.py
ENV CARGO_BUILD_JOBS=1
RUN pip install --no-cache-dir torch==2.5.1 --index-url https://download.pytorch.org/whl/cpu
RUN pip install --no-cache-dir numpy==2.2.6 numba==0.61.2 transformers==4.48.3 sentencepiece==0.2.3 protobuf==7.36.1 pysimdjson tqdm psutil fastapi uvicorn maturin \
    && pip install --no-cache-dir --no-deps /opt/softmatcha2 \
    && maturin build --release --manifest-path /opt/softmatcha2/rust/Cargo.toml --interpreter python --out /tmp/wheels \
    && pip install --no-cache-dir /tmp/wheels/*.whl
WORKDIR /app
ENV HF_HUB_OFFLINE=1 TRANSFORMERS_OFFLINE=1 HF_HUB_DISABLE_TELEMETRY=1
LABEL org.opencontainers.image.source="https://github.com/softmatcha/softmatcha2" \
      org.opencontainers.image.revision="b37e104741465a31425db5f07202d8065af7d571"
CMD ["python", "-m", "uvicorn", "service:app", "--host", "0.0.0.0", "--port", "8002"]
