import { Head, router, useForm } from '@inertiajs/react';
import { Mail, RefreshCw, RotateCcw, Send, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Badge from '@/Components/Badge';
import Button from '@/Components/Button';
import Card from '@/Components/Card';
import ConfirmDialog from '@/Components/ConfirmDialog';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import { formatDateTime } from '@/lib/format';
import type { GeneralSettings, WhatsAppHealth } from '@/types/models';

type Props = {
    settings: GeneralSettings;
    api_configured: boolean;
    whatsapp_group_id: string | null;
    alert_emails: string[];
    health: WhatsAppHealth;
    mail_configured: boolean;
};

const healthBadge = { true: ['success', 'Tersambung'], false: ['danger', 'Terputus'], null: ['neutral', 'Belum dicek'] } as const;

/** Nilai read-only dari .env; kosong → peringatan. */
function EnvValue({ label, envKey, value, mono, hint }: { label: string; envKey: string; value: string; mono?: boolean; hint?: string }) {
    if (!value) {
        return (
            <p role="status" className="flex items-start gap-2 text-caption text-ink-2">
                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-warning-fg" strokeWidth={1.75} aria-hidden />
                <span>
                    <code className="font-mono">{envKey}</code> belum diatur di .env
                    {hint && <span className="block text-muted">{hint}</span>}
                </span>
            </p>
        );
    }
    return (
        <div className="text-caption">
            <p className="text-muted">{label}</p>
            <p className={`break-all text-ink ${mono ? 'font-mono' : ''}`}>{value}</p>
            <p className="text-muted">
                Diatur di .env (<code className="font-mono">{envKey}</code>)
            </p>
        </div>
    );
}

const groupIdHint = 'Cari ID grup lewat Swagger wwebjs-api (/api-docs → GET /client/getChats/{session}, chat dengan isGroup: true)';

export default function General({ settings, api_configured, whatsapp_group_id, alert_emails, health, mail_configured }: Props) {
    const form = useForm({
        check_time: settings.check_time,
        // String agar field bisa dikosongkan saat mengetik; Laravel memvalidasi `integer`.
        overdue_interval_days: String(settings.overdue_interval_days),
        enabled: settings.enabled,
    });
    const { data, setData, errors } = form;
    const [testing, setTesting] = useState(false);
    const [mailing, setMailing] = useState(false);
    const [checking, setChecking] = useState(false);
    const [confirmRestart, setConfirmRestart] = useState(false);
    const [restarting, setRestarting] = useState(false);

    const ref = useRef<HTMLFormElement>(null);
    const errorKeys = Object.keys(errors).join();
    useEffect(() => ref.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), [errorKeys]);

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.put(route('settings.general.update'), { preserveScroll: true });
    };
    const sendTest = () =>
        router.post(route('settings.general.test'), {}, { preserveScroll: true, onStart: () => setTesting(true), onFinish: () => setTesting(false) });

    const sendTestEmail = () =>
        router.post(route('settings.general.test-email'), {}, { preserveScroll: true, onStart: () => setMailing(true), onFinish: () => setMailing(false) });
    const checkHealth = () =>
        router.post(route('settings.general.health'), {}, { preserveScroll: true, onStart: () => setChecking(true), onFinish: () => setChecking(false) });
    const restartWhatsApp = () =>
        router.post(
            route('settings.general.restart-whatsapp'),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setConfirmRestart(false);
                    setRestarting(true);
                },
                onFinish: () => setRestarting(false),
            },
        );
    const [badgeColor, badgeLabel] = healthBadge[String(health.connected ?? null) as keyof typeof healthBadge];

    return (
        <>
            <Head title="Settings Umum" />
            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <Card title="Reminder & WhatsApp">
                    <form ref={ref} onSubmit={submit} className="flex flex-col gap-5">
                        <Field
                            label="Jam pengecekan & pengiriman harian"
                            hint="Scheduler menjalankan reminders:check setiap hari pada jam ini (Asia/Jakarta)."
                            error={errors.check_time}
                        >
                            {(c) => (
                                <Input
                                    {...c}
                                    type="time"
                                    name="check_time"
                                    required
                                    value={data.check_time}
                                    onChange={(e) => setData('check_time', e.target.value)}
                                    className="max-w-48 tabular-nums"
                                />
                            )}
                        </Field>
                        <Field
                            label="Interval reminder setelah expired (hari)"
                            hint="1 = kirim setiap hari sampai dibayar / di-stop."
                            error={errors.overdue_interval_days}
                        >
                            {(c) => (
                                <Input
                                    {...c}
                                    type="number"
                                    name="overdue_interval_days"
                                    inputMode="numeric"
                                    required
                                    min={1}
                                    max={30}
                                    step={1}
                                    value={data.overdue_interval_days}
                                    onChange={(e) => setData('overdue_interval_days', e.target.value)}
                                    className="max-w-48 tabular-nums"
                                />
                            )}
                        </Field>

                        <div className="flex flex-col gap-2">
                            <label className="group flex cursor-pointer items-start gap-3">
                                <input
                                    type="checkbox"
                                    role="switch"
                                    name="enabled"
                                    checked={data.enabled}
                                    onChange={(e) => setData('enabled', e.target.checked)}
                                    aria-invalid={Boolean(errors.enabled)}
                                    className="peer sr-only"
                                />
                                {/* Track & knob dekoratif; status dibaca dari checkbox di atas. */}
                                <span
                                    aria-hidden
                                    className="relative mt-0.5 h-6 w-10 shrink-0 rounded-full bg-neutral-bg transition-colors duration-200 ease-out peer-checked:bg-success-fg peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-surface motion-reduce:transition-none after:absolute after:left-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-surface-2 after:shadow-[0_1px_2px_rgb(0_0_0/0.15)] after:transition-transform after:duration-200 after:ease-out peer-checked:after:translate-x-4 motion-reduce:after:transition-none"
                                />
                                <span className="text-body text-ink">
                                    Pengiriman aktif <span className="text-muted">(jika dimatikan, job tetap di antrean)</span>
                                </span>
                            </label>
                            {errors.enabled && <p className="text-caption text-danger-fg">{errors.enabled}</p>}
                        </div>

                        <div className="flex justify-end border-t border-line pt-5">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        </div>
                    </form>
                </Card>

                <div className="flex flex-col gap-6">
                    <Card title="Status WhatsApp">
                        <div className="flex flex-col gap-3">
                            <div>
                                <Badge color={badgeColor}>{badgeLabel}</Badge>
                            </div>
                            {(health.state || health.message) && (
                                <p className="break-words text-caption text-ink-2">
                                    {health.state && <code className="font-mono">{health.state}</code>}
                                    {health.state && health.message && ' · '}
                                    {health.message}
                                </p>
                            )}
                            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-caption">
                                {health.since && (
                                    <>
                                        <dt className="text-muted">Sejak</dt>
                                        <dd className="tabular-nums text-ink">{formatDateTime(health.since)}</dd>
                                    </>
                                )}
                                <dt className="text-muted">Terakhir dicek</dt>
                                <dd className="tabular-nums text-ink">{health.checked_at ? formatDateTime(health.checked_at) : '–'}</dd>
                            </dl>
                            <div className="border-t border-line pt-3">
                                <EnvValue
                                    label="ID grup WhatsApp"
                                    envKey="WHATSAPP_GROUP_ID"
                                    value={whatsapp_group_id ?? ''}
                                    mono
                                    hint={groupIdHint}
                                />
                            </div>
                            {health.connected === false && (
                                <ol className="list-decimal border-t border-line pl-5 pt-3 text-caption text-ink-2 marker:text-muted">
                                    <li>Pastikan wwebjs-api berjalan.</li>
                                    <li>Tekan Restart WhatsApp.</li>
                                    <li>Scan QR bila diminta.</li>
                                </ol>
                            )}
                            <div className="flex flex-wrap gap-3 pt-1">
                                <Button
                                    variant="secondary"
                                    icon={RefreshCw}
                                    onClick={checkHealth}
                                    disabled={checking || restarting}
                                    aria-busy={checking}
                                >
                                    {checking ? 'Mengecek…' : 'Cek sekarang'}
                                </Button>
                                <Button
                                    variant="secondary"
                                    icon={RotateCcw}
                                    onClick={() => setConfirmRestart(true)}
                                    disabled={restarting || checking}
                                    aria-busy={restarting}
                                >
                                    {restarting ? 'Merestart… (bisa sampai 2 menit)' : 'Restart WhatsApp'}
                                </Button>
                            </div>
                        </div>
                    </Card>

                    <Card title="Pesan uji">
                        <div className="mb-4">
                            <EnvValue label="Email penerima peringatan" envKey="WHATSAPP_ALERT_EMAILS" value={alert_emails.join(', ')} />
                        </div>
                        <div className="flex flex-wrap gap-3">
                            <Button variant="secondary" icon={Send} onClick={sendTest} disabled={testing} aria-busy={testing}>
                                {testing ? 'Mengirim…' : 'Kirim pesan uji'}
                            </Button>
                            <Button variant="secondary" icon={Mail} onClick={sendTestEmail} disabled={mailing} aria-busy={mailing}>
                                {mailing ? 'Mengirim…' : 'Kirim email uji'}
                            </Button>
                        </div>
                    </Card>

                    {!api_configured && (
                        <div role="status" className="flex items-start gap-3 rounded-card bg-warning-bg p-4 text-caption text-ink-2">
                            <TriangleAlert className="mt-0.5 size-5 shrink-0 text-warning-fg" strokeWidth={1.75} aria-hidden />
                            <p>
                                API WhatsApp belum diatur di .env (<code className="font-mono">WHATSAPP_API_URL</code>,{' '}
                                <code className="font-mono">WHATSAPP_SESSION_ID</code>; <code className="font-mono">WHATSAPP_API_KEY</code> bila
                                server memakai API key).
                            </p>
                        </div>
                    )}

                    {!mail_configured && (
                        <div role="status" className="flex items-start gap-3 rounded-card bg-warning-bg p-4 text-caption text-ink-2">
                            <TriangleAlert className="mt-0.5 size-5 shrink-0 text-warning-fg" strokeWidth={1.75} aria-hidden />
                            <p>
                                Server email belum diatur di .env (<code className="font-mono">MAIL_MAILER</code>,{' '}
                                <code className="font-mono">MAIL_HOST</code>, <code className="font-mono">MAIL_USERNAME</code>,{' '}
                                <code className="font-mono">MAIL_PASSWORD</code>, <code className="font-mono">MAIL_FROM_ADDRESS</code>)
                            </p>
                        </div>
                    )}
                </div>
            </div>

            <ConfirmDialog
                open={confirmRestart}
                onClose={() => setConfirmRestart(false)}
                onConfirm={restartWhatsApp}
                title="Restart session WhatsApp?"
                message="WhatsApp Web di server akan dimuat ulang memakai login tersimpan (biasanya 10–60 detik, paling lama ±2 menit). Tidak perlu scan QR selama login masih berlaku. Pesan yang antre tetap aman."
                confirmLabel="Restart WhatsApp"
            />
        </>
    );
}
