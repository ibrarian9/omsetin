import axios from 'axios';
import { notifyError, toFriendlyErrorMessage } from './utils/notifications';

declare global {
    interface Window {
        axios: typeof axios;
    }
}

window.axios = axios;
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

window.axios.interceptors.response.use(
    (response) => response,
    (error) => {
        const silent = Boolean((error?.config as { silentError?: boolean } | undefined)?.silentError);
        if (!silent && typeof window !== 'undefined') {
            notifyError(toFriendlyErrorMessage(error));
        }
        return Promise.reject(error);
    }
);

