import InputError from '@/components/input-error';
import { PageTemplate } from '@/components/page-template';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { Copy, KeyRound, ShieldAlert, ShieldCheck } from 'lucide-react';
import QRCode from 'qrcode';
import { FormEventHandler, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

declare const route: (name: string) => string;

interface Props {
    enabled: boolean;
    required: boolean;
    confirmedAt: string | null;
    recoveryCodesLeft: number;
    setup: { secret: string; otpauthUrl: string } | null;
    recoveryCodes: string[] | null;
}

export default function TwoFactor({ enabled, required, confirmedAt, recoveryCodesLeft, setup, recoveryCodes }: Props) {
    const { t } = useTranslation();

    return (
        <PageTemplate
            title={t('Two-factor sign-in')}
            url="/profile/two-factor"
            description={t('A code from your phone as well as your password when you sign in')}
        >
            <div className="max-w-2xl space-y-6">
                {required && !enabled && (
                    <div className="flex gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">
                        <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0" />
                        <p>
                            {t(
                                'Owners and the super admin must use two-factor sign-in. Set it up below to carry on: it takes about two minutes and needs your phone.',
                            )}
                        </p>
                    </div>
                )}

                {recoveryCodes && recoveryCodes.length > 0 && <RecoveryCodes codes={recoveryCodes} />}

                {enabled ? (
                    <Enabled required={required} confirmedAt={confirmedAt} recoveryCodesLeft={recoveryCodesLeft} />
                ) : setup ? (
                    <Setup setup={setup} />
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <ShieldCheck className="h-5 w-5" />
                                {t('Two-factor sign-in is off')}
                            </CardTitle>
                            <CardDescription>
                                {t(
                                    'You will need an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator (free in the app stores). When you sign in, the app shows a 6-digit code to type after your password, so a stolen password alone is not enough.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button onClick={() => router.post(route('two-factor.start'))}>{t('Set up two-factor sign-in')}</Button>
                        </CardContent>
                    </Card>
                )}
            </div>
        </PageTemplate>
    );
}

function Setup({ setup }: { setup: { secret: string; otpauthUrl: string } }) {
    const { t } = useTranslation();
    const [qr, setQr] = useState<string | null>(null);
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    useEffect(() => {
        QRCode.toDataURL(setup.otpauthUrl, { width: 220, margin: 1 }).then(setQr);
    }, [setup.otpauthUrl]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.confirm'), { preserveScroll: true });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-lg">{t('Set up your authenticator app')}</CardTitle>
                <CardDescription>{t('Three steps. Keep this page open until you finish.')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-6">
                <ol className="list-decimal space-y-1 pl-5 text-sm">
                    <li>{t('Install Google Authenticator or Microsoft Authenticator on your phone, if you do not have one.')}</li>
                    <li>{t('In the app, add an account and scan this QR code.')}</li>
                    <li>{t('Type the 6-digit code the app shows, and press Turn on.')}</li>
                </ol>

                <div className="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
                    <div className="rounded-lg border bg-white p-2">
                        {qr ? (
                            <img src={qr} alt={t('QR code for the authenticator app')} width={220} height={220} />
                        ) : (
                            <div className="h-[220px] w-[220px]" />
                        )}
                    </div>
                    <div className="space-y-2 text-sm">
                        <p className="text-muted-foreground">{t('Can\'t scan? Choose "Enter a setup key" in the app and type:')}</p>
                        <p className="font-mono text-base font-semibold tracking-wider break-all">{setup.secret}</p>
                        <p className="text-muted-foreground">{t('Time based. The account name can be anything.')}</p>
                    </div>
                </div>

                <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
                    <div>
                        <Label htmlFor="code">{t('Code from the app')}</Label>
                        <Input
                            id="code"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={7}
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value.replace(/[^\d ]/g, ''))}
                            placeholder="123 456"
                            className="w-40 text-center font-mono text-lg tracking-[0.3em]"
                        />
                    </div>
                    <Button type="submit" disabled={processing || data.code.replace(/\D/g, '').length !== 6}>
                        {t('Turn on')}
                    </Button>
                    <InputError message={errors.code} className="w-full" />
                </form>
            </CardContent>
        </Card>
    );
}

function RecoveryCodes({ codes }: { codes: string[] }) {
    const { t } = useTranslation();
    const [copied, setCopied] = useState(false);
    const copy = () => {
        navigator.clipboard?.writeText(codes.join('\n')).then(() => setCopied(true));
    };

    return (
        <Card className="border-emerald-300 dark:border-emerald-700">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-lg">
                    <KeyRound className="h-5 w-5" />
                    {t('Save your recovery codes now')}
                </CardTitle>
                <CardDescription>
                    {t(
                        'If you lose your phone, each of these codes lets you sign in once. Keep them somewhere safe away from your phone, such as a password manager or printed in a drawer. They are shown only this once.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="bg-muted grid grid-cols-2 gap-2 rounded-lg p-4 font-mono text-sm">
                    {codes.map((code) => (
                        <span key={code}>{code}</span>
                    ))}
                </div>
                <div className="flex gap-2">
                    <Button variant="outline" onClick={copy}>
                        <Copy className="mr-2 h-4 w-4" />
                        {copied ? t('Copied') : t('Copy codes')}
                    </Button>
                    <Button variant="outline" onClick={() => window.print()}>
                        {t('Print')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}

function Enabled({ required, confirmedAt, recoveryCodesLeft }: { required: boolean; confirmedAt: string | null; recoveryCodesLeft: number }) {
    const { t } = useTranslation();
    const codesForm = useForm({ password: '' });
    const offForm = useForm({ password: '' });

    const newCodes: FormEventHandler = (e) => {
        e.preventDefault();
        codesForm.post(route('two-factor.recovery-codes'), { preserveScroll: true, onFinish: () => codesForm.reset() });
    };
    const turnOff: FormEventHandler = (e) => {
        e.preventDefault();
        offForm.delete(route('two-factor.destroy'), { preserveScroll: true, onFinish: () => offForm.reset() });
    };

    return (
        <>
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <ShieldCheck className="h-5 w-5 text-emerald-600" />
                        {t('Two-factor sign-in is on')}
                        {required && <Badge variant="secondary">{t('Required for your role')}</Badge>}
                    </CardTitle>
                    <CardDescription>
                        {confirmedAt ? `${t('On since')} ${confirmedAt}. ` : ''}
                        {t('You enter a code from your authenticator app each time you sign in.')}
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-3">
                    <p className="text-sm">
                        {t('Recovery codes left:')} <strong>{recoveryCodesLeft}</strong>
                        {recoveryCodesLeft <= 2 && <span className="text-amber-700 dark:text-amber-400"> {t('Make new ones soon.')}</span>}
                    </p>
                    <form onSubmit={newCodes} className="flex flex-wrap items-end gap-3">
                        <div>
                            <Label htmlFor="codes-password">{t('Your password')}</Label>
                            <Input
                                id="codes-password"
                                type="password"
                                autoComplete="current-password"
                                value={codesForm.data.password}
                                onChange={(e) => codesForm.setData('password', e.target.value)}
                                className="w-56"
                            />
                        </div>
                        <Button type="submit" variant="outline" disabled={codesForm.processing || !codesForm.data.password}>
                            {t('Make new recovery codes')}
                        </Button>
                        <InputError message={codesForm.errors.password} className="w-full" />
                    </form>
                    <p className="text-muted-foreground text-xs">
                        {t('Got a new phone? Ask the system administrator to reset your two-factor sign-in, then set it up again here.')}
                    </p>
                </CardContent>
            </Card>

            {!required && (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">{t('Turn off two-factor sign-in')}</CardTitle>
                        <CardDescription>{t('You will sign in with your password only.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={turnOff} className="flex flex-wrap items-end gap-3">
                            <div>
                                <Label htmlFor="off-password">{t('Your password')}</Label>
                                <Input
                                    id="off-password"
                                    type="password"
                                    autoComplete="current-password"
                                    value={offForm.data.password}
                                    onChange={(e) => offForm.setData('password', e.target.value)}
                                    className="w-56"
                                />
                            </div>
                            <Button type="submit" variant="destructive" disabled={offForm.processing || !offForm.data.password}>
                                {t('Turn off')}
                            </Button>
                            <InputError message={offForm.errors.password} className="w-full" />
                        </form>
                    </CardContent>
                </Card>
            )}
        </>
    );
}
