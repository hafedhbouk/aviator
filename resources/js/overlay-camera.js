/*
 * Viseur avec calque (complément « Évolutions du parc », lot C2a) : caméra arrière ouverte dans la
 * page (getUserMedia), photo du départ du même angle en transparence par-dessus, déclenchement
 * dans un canvas. Rend un fichier JPEG, que l'appelant envoie par le circuit habituel des photos
 * (inspection.js) ou, pour la page d'essai, affiche sans l'enregistrer.
 *
 * Exige une connexion https (contexte sécurisé) et l'autorisation de la caméra.
 */

const QUALITY = 0.85;

function cameraError(error) {
    if (!window.isSecureContext) {
        return 'La caméra exige une connexion sécurisée (https).';
    }

    switch (error?.name) {
        case 'NotAllowedError':
        case 'SecurityError':
            return 'Accès à la caméra refusé : autorisez la caméra pour ce site dans le navigateur, puis réessayez.';
        case 'NotFoundError':
        case 'OverconstrainedError':
            return 'Aucune caméra utilisable n’a été trouvée sur cet appareil.';
        case 'NotReadableError':
            return 'La caméra est utilisée par une autre application : fermez-la, puis réessayez.';
        default:
            return 'La caméra n’a pas pu s’ouvrir : utilisez le bouton « Prendre une photo » habituel.';
    }
}

function overlayCamera() {
    return {
        open: false,
        starting: false,
        error: null,
        opacity: 40,
        stream: null,
        settings: null,
        supported: Boolean(navigator.mediaDevices?.getUserMedia),

        async start() {
            this.error = null;

            if (!this.supported) {
                this.error = cameraError({ name: 'NotSupported' });
                return;
            }

            this.starting = true;

            try {
                this.stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1440 } },
                });
                this.open = true;
                await this.$nextTick();
                this.$refs.video.srcObject = this.stream;
                await this.$refs.video.play();
                this.settings = this.stream.getVideoTracks()[0]?.getSettings() ?? null;
            } catch (error) {
                this.stop();
                this.error = cameraError(error);
            } finally {
                this.starting = false;
            }
        },

        stop() {
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
            this.open = false;
        },

        /** Image courante du viseur, en JPEG, sans le calque. */
        async capture() {
            const video = this.$refs.video;
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));
            this.stop();

            return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
        },

        description() {
            if (!this.settings) {
                return '';
            }

            const facing = { environment: 'caméra arrière', user: 'caméra avant' }[this.settings.facingMode] ?? 'caméra';

            return `${facing} · ${this.settings.width ?? '?'} × ${this.settings.height ?? '?'} px`;
        },
    };
}

window.aviatorOverlayCamera = overlayCamera;
