import { useEffect, useState } from 'react';

const formatCountdown = (sec) =>
    `${String(Math.floor(sec / 60)).padStart(2, '0')}:${String(sec % 60).padStart(2, '0')}`;

const calcRemaining = (isoString) => {
    if (!isoString) return 0;
    return Math.max(0, Math.floor((new Date(isoString).getTime() - Date.now()) / 1000));
};

export default function CountdownTimer({ expiresAtIso, onExpire }) {
    const [remaining, setRemaining] = useState(() => calcRemaining(expiresAtIso));

    useEffect(() => {
        const next = calcRemaining(expiresAtIso);
        setRemaining(next);
        if (next === 0) {
            onExpire?.();
            return undefined;
        }

        const timer = window.setInterval(() => {
            const left = calcRemaining(expiresAtIso);
            setRemaining(left);
            if (left === 0) {
                window.clearInterval(timer);
                onExpire?.();
            }
        }, 1000);

        return () => window.clearInterval(timer);
    }, [expiresAtIso]);

    return (
        <span className="font-mono text-base font-bold tabular-nums">
            {formatCountdown(remaining)}
        </span>
    );
}
