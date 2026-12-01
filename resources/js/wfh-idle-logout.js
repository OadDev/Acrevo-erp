// Client-side half of the WFH idle auto-logout (see
// App\Http\Middleware\EnforceWfhIdleLogout for the backend-enforced
// half, which is what actually guarantees the session expires even if
// this script never runs). Tracks real mouse/keyboard/touch activity,
// not just page loads, and warns 1 minute before logging out.
export function wfhIdleLogout() {
    return {
        warning: false,
        secondsLeft: 60,
        idleTimer: null,
        warnTimer: null,
        countdownTimer: null,
        heartbeatThrottle: null,

        init() {
            const config = window.wfhAutoLogout;
            if (!config || !config.enabled) {
                return;
            }

            const idleMs = config.idleMinutes * 60 * 1000;
            const warnAtMs = Math.max(idleMs - 60000, 0);

            const resetTimers = () => {
                this.warning = false;
                clearTimeout(this.idleTimer);
                clearTimeout(this.warnTimer);
                clearInterval(this.countdownTimer);

                this.warnTimer = setTimeout(() => this.showWarning(), warnAtMs);
                this.idleTimer = setTimeout(() => this.forceLogout(), idleMs);
            };

            const onActivity = () => {
                if (this.warning) {
                    return; // Only the "Stay Logged In" button clears the warning once it's shown.
                }

                resetTimers();
                this.sendHeartbeat();
            };

            ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach((event) => {
                window.addEventListener(event, onActivity, { passive: true });
            });

            resetTimers();
        },

        showWarning() {
            this.warning = true;
            this.secondsLeft = 60;
            this.countdownTimer = setInterval(() => {
                this.secondsLeft -= 1;
                if (this.secondsLeft <= 0) {
                    clearInterval(this.countdownTimer);
                }
            }, 1000);
        },

        stayLoggedIn() {
            this.warning = false;
            clearInterval(this.countdownTimer);
            clearTimeout(this.idleTimer);
            clearTimeout(this.warnTimer);
            this.sendHeartbeat();

            const config = window.wfhAutoLogout;
            const idleMs = config.idleMinutes * 60 * 1000;
            this.warnTimer = setTimeout(() => this.showWarning(), Math.max(idleMs - 60000, 0));
            this.idleTimer = setTimeout(() => this.forceLogout(), idleMs);
        },

        sendHeartbeat() {
            // Throttled - frequent mouse movement shouldn't spam the server
            // with a request on every single event.
            if (this.heartbeatThrottle) {
                return;
            }
            this.heartbeatThrottle = setTimeout(() => {
                this.heartbeatThrottle = null;
            }, 20000);

            fetch('/heartbeat', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
            }).catch(() => {});
        },

        forceLogout() {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '/logout';
            form.innerHTML = `<input type="hidden" name="_token" value="${document.querySelector('meta[name="csrf-token"]').content}">`;
            document.body.appendChild(form);
            form.submit();
        },
    };
}
