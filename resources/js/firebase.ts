import { initializeApp, getApps, type FirebaseApp } from 'firebase/app';
import { getAnalytics, isSupported, type Analytics } from 'firebase/analytics';
import { getAuth, GoogleAuthProvider, signInWithPopup, signOut, type Auth } from 'firebase/auth';

const firebaseConfig = {
    apiKey: import.meta.env.VITE_FIREBASE_API_KEY,
    authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN,
    projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID,
    storageBucket: import.meta.env.VITE_FIREBASE_STORAGE_BUCKET,
    messagingSenderId: import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID,
    appId: import.meta.env.VITE_FIREBASE_APP_ID,
    measurementId: import.meta.env.VITE_FIREBASE_MEASUREMENT_ID,
};

const isFirebaseAuthEnabled = Boolean(
    firebaseConfig.apiKey && firebaseConfig.authDomain && firebaseConfig.projectId
);

let app: FirebaseApp | null = null;
let auth: Auth | null = null;
let analytics: Analytics | null = null;

if (isFirebaseAuthEnabled) {
    app = getApps().length === 0 ? initializeApp(firebaseConfig) : getApps()[0];
    auth = getAuth(app);

    // Initialize Analytics if supported in this browser environment
    if (typeof window !== 'undefined') {
        isSupported().then((supported) => {
            if (supported && app) {
                analytics = getAnalytics(app);
            }
        });
    }
}

export async function signInWithFirebaseGoogle(): Promise<string> {
    if (!auth) {
        throw new Error('Konfigurasi Firebase Auth pada frontend belum lengkap.');
    }

    const provider = new GoogleAuthProvider();
    provider.setCustomParameters({ prompt: 'select_account' });

    try {
        const result = await signInWithPopup(auth, provider);
        const idToken = await result.user.getIdToken();
        // Firebase client session is only needed to obtain the verified ID token for Laravel session login
        await signOut(auth).catch(() => undefined);
        return idToken;
    } catch (error: any) {
        const code = String(error?.code || '');
        if (code === 'auth/popup-closed-by-user' || code === 'auth/cancelled-popup-request') {
            throw new Error('Popup login Google ditutup sebelum selesai.');
        }
        if (code === 'auth/popup-blocked') {
            throw new Error('Browser memblokir popup login Google. Izinkan popup lalu coba lagi.');
        }
        if (code === 'auth/operation-not-allowed' || code === 'auth/configuration-not-found') {
            throw new Error(
                'Provider Google Sign-In belum diaktifkan di Firebase Console (Authentication -> Sign-in method -> Google).'
            );
        }
        if (code === 'auth/unauthorized-domain') {
            throw new Error(
                'Domain situs ini belum didaftarkan di Firebase Console (Authentication -> Settings -> Authorized domains).'
            );
        }
        throw new Error(error?.message || 'Gagal autentikasi akun Google melalui Firebase.');
    }
}

export { app, auth, analytics, firebaseConfig, isFirebaseAuthEnabled };
