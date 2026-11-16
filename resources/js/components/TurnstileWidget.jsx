import { useCallback, useEffect, useImperativeHandle, useRef, useState } from 'react';

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

let scriptPromise = null;

// Load Cloudflare's script once for the whole app, however many forms use the widget.
function loadTurnstile() {
    if (window.turnstile) return Promise.resolve(window.turnstile);

    if (!scriptPromise) {
        scriptPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = SCRIPT_SRC;
            script.async = true;
            script.defer = true;
            script.onload = () => resolve(window.turnstile);
            script.onerror = () => {
                scriptPromise = null;
                script.remove();
                reject(new Error('Turnstile script failed to load'));
            };
            document.head.appendChild(script);
        });
    }

    return scriptPromise;
}

// The public site key is handed over by the server in <meta name="turnstile-site-key">,
// and only while the check is active. No key means: no widget, no token sent.
export const getTurnstileSiteKey = () =>
    document.querySelector('meta[name="turnstile-site-key"]')?.getAttribute('content') || '';

/**
 * State a form needs to use <TurnstileWidget />.
 * `enabled` is false when the server has no active Turnstile configuration.
 * Call `reset()` after every failed submission: a token can only be used once.
 */
export function useTurnstile() {
    const [siteKey] = useState(getTurnstileSiteKey);
    const [token, setToken] = useState('');
    const widgetRef = useRef(null);

    const reset = useCallback(() => {
        setToken('');
        widgetRef.current?.reset();
    }, []);

    return { enabled: Boolean(siteKey), siteKey, token, setToken, reset, widgetRef };
}

export default function TurnstileWidget({ siteKey, onToken, widgetRef, theme = 'auto', className = '' }) {
    const containerRef = useRef(null);
    const widgetIdRef = useRef(null);
    const onTokenRef = useRef(onToken);
    const [loadFailed, setLoadFailed] = useState(false);

    useEffect(() => {
        onTokenRef.current = onToken;
    }, [onToken]);

    useEffect(() => {
        let cancelled = false;

        loadTurnstile()
            .then((turnstile) => {
                if (cancelled || !containerRef.current) return;
                setLoadFailed(false);
                widgetIdRef.current = turnstile.render(containerRef.current, {
                    sitekey: siteKey,
                    theme,
                    // "flexible" needs at least 300px; on a narrower column use Cloudflare's compact size.
                    size: containerRef.current.clientWidth < 300 ? 'compact' : 'flexible',
                    callback: (token) => onTokenRef.current?.(token),
                    'expired-callback': () => onTokenRef.current?.(''),
                    'error-callback': () => onTokenRef.current?.(''),
                });
            })
            .catch(() => {
                if (!cancelled) setLoadFailed(true);
            });

        return () => {
            cancelled = true;
            if (widgetIdRef.current !== null && window.turnstile) {
                window.turnstile.remove(widgetIdRef.current);
            }
            widgetIdRef.current = null;
        };
    }, [siteKey, theme]);

    useImperativeHandle(widgetRef, () => ({
        reset: () => {
            if (widgetIdRef.current !== null && window.turnstile) {
                window.turnstile.reset(widgetIdRef.current);
            }
        },
    }), []);

    return (
        <div className={className}>
            <div ref={containerRef} className="min-h-[65px] w-full" />
            {loadFailed && (
                <p role="alert" className="mt-1.5 text-[11px] font-bold text-red-300">
                    The security check could not load. Check your connection or turn off any content blocker, then refresh the page.
                </p>
            )}
        </div>
    );
}
