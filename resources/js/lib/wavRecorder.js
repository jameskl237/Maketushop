/**
 * Enregistre le micro et rend un fichier WAV 16 kHz mono.
 *
 * Chaque navigateur enregistre dans son propre format (webm, ogg, mp4…), que
 * l'IA ne lit pas toujours. On décode donc l'enregistrement puis on le
 * réencode en WAV, un format universel : ~32 Ko par seconde, 2 min ≈ 4 Mo.
 */

const TARGET_RATE = 16000;

export function isRecordingSupported() {
    return Boolean(
        typeof window !== 'undefined'
            && window.isSecureContext
            && navigator.mediaDevices?.getUserMedia
            && window.MediaRecorder
            && (window.AudioContext || window.webkitAudioContext),
    );
}

export async function startRecording() {
    const stream = await navigator.mediaDevices.getUserMedia({
        audio: { echoCancellation: true, noiseSuppression: true, channelCount: 1 },
    });

    const recorder = new MediaRecorder(stream);
    const chunks = [];
    const startedAt = Date.now();

    recorder.addEventListener('dataavailable', (event) => {
        if (event.data.size > 0) chunks.push(event.data);
    });
    recorder.start();

    const release = () => stream.getTracks().forEach((track) => track.stop());

    return {
        startedAt,

        /** Arrête l'enregistrement et renvoie { blob (WAV), duration (s) }. */
        stop: () =>
            new Promise((resolve, reject) => {
                recorder.addEventListener(
                    'stop',
                    async () => {
                        release();
                        try {
                            const recorded = new Blob(chunks, { type: recorder.mimeType });
                            const blob = await toWav(recorded);
                            resolve({ blob, duration: (Date.now() - startedAt) / 1000 });
                        } catch (error) {
                            reject(error);
                        }
                    },
                    { once: true },
                );
                recorder.stop();
            }),

        /** Abandonne sans rien produire (fermeture de la fenêtre…). */
        cancel: () => {
            if (recorder.state !== 'inactive') recorder.stop();
            release();
        },
    };
}

async function toWav(blob) {
    const Context = window.AudioContext || window.webkitAudioContext;
    const context = new Context();

    try {
        const decoded = await context.decodeAudioData(await blob.arrayBuffer());

        // Rééchantillonnage en 16 kHz mono : c'est la résolution que l'IA utilise de toute façon.
        const length = Math.max(1, Math.ceil(decoded.duration * TARGET_RATE));
        const offline = new OfflineAudioContext(1, length, TARGET_RATE);
        const source = offline.createBufferSource();
        source.buffer = decoded;
        source.connect(offline.destination);
        source.start();
        const rendered = await offline.startRendering();

        return encodeWav(rendered.getChannelData(0), TARGET_RATE);
    } finally {
        context.close();
    }
}

function encodeWav(samples, sampleRate) {
    const buffer = new ArrayBuffer(44 + samples.length * 2);
    const view = new DataView(buffer);
    const writeString = (offset, text) => {
        for (let i = 0; i < text.length; i++) view.setUint8(offset + i, text.charCodeAt(i));
    };

    writeString(0, 'RIFF');
    view.setUint32(4, 36 + samples.length * 2, true);
    writeString(8, 'WAVE');
    writeString(12, 'fmt ');
    view.setUint32(16, 16, true); // taille du bloc fmt
    view.setUint16(20, 1, true); // PCM
    view.setUint16(22, 1, true); // mono
    view.setUint32(24, sampleRate, true);
    view.setUint32(28, sampleRate * 2, true); // octets par seconde
    view.setUint16(32, 2, true); // octets par échantillon
    view.setUint16(34, 16, true); // bits par échantillon
    writeString(36, 'data');
    view.setUint32(40, samples.length * 2, true);

    let offset = 44;
    for (let i = 0; i < samples.length; i++, offset += 2) {
        const s = Math.max(-1, Math.min(1, samples[i]));
        view.setInt16(offset, s < 0 ? s * 0x8000 : s * 0x7fff, true);
    }

    return new Blob([view], { type: 'audio/wav' });
}
