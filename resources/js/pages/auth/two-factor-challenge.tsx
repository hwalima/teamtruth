import { useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import AuthButton from '@/components/auth/auth-button';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useBrand } from '@/contexts/BrandContext';
import { THEME_COLORS } from '@/hooks/use-appearance';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslation } from 'react-i18next';

declare const route: (name: string) => string;

export default function TwoFactorChallenge() {
    const { t } = useTranslation();
    const { themeColor, customColor } = useBrand();
    const primaryColor = themeColor === 'custom' ? customColor : THEME_COLORS[themeColor as keyof typeof THEME_COLORS];
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ code: '', recovery_code: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.challenge.store'), { onFinish: () => reset() });
    };

    const toggle = () => {
        setUseRecovery(!useRecovery);
        reset();
        clearErrors();
    };

    return (
        <AuthLayout
            title={t('Two-factor sign-in')}
            description={
                useRecovery
                    ? t('Enter one of the recovery codes you saved when you set up two-factor sign-in.')
                    : t('Open your authenticator app and enter the 6-digit code it shows for this account.')
            }
            icon={<ShieldCheck className="h-7 w-7" style={{ color: primaryColor }} />}
        >
            <form onSubmit={submit} className="space-y-5">
                {useRecovery ? (
                    <div>
                        <Label htmlFor="recovery_code" className="mb-2 block font-medium text-gray-700 dark:text-gray-300">
                            {t('Recovery code')}
                        </Label>
                        <Input
                            id="recovery_code"
                            autoFocus
                            autoComplete="one-time-code"
                            value={data.recovery_code}
                            onChange={(e) => setData('recovery_code', e.target.value)}
                            placeholder="abcde-12345"
                            className="w-full rounded-lg border-gray-300 bg-white font-mono dark:border-gray-600 dark:bg-gray-700"
                        />
                        <InputError message={errors.recovery_code} />
                    </div>
                ) : (
                    <div>
                        <Label htmlFor="code" className="mb-2 block font-medium text-gray-700 dark:text-gray-300">
                            {t('Code')}
                        </Label>
                        <Input
                            id="code"
                            autoFocus
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={7}
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value.replace(/[^\d ]/g, ''))}
                            placeholder="123 456"
                            className="w-full rounded-lg border-gray-300 bg-white text-center font-mono text-lg tracking-[0.3em] dark:border-gray-600 dark:bg-gray-700"
                        />
                        <InputError message={errors.code} />
                    </div>
                )}

                <AuthButton processing={processing}>{t('Sign in')}</AuthButton>

                <p className="text-center text-sm text-gray-600 dark:text-gray-400">
                    <button type="button" onClick={toggle} className="font-medium underline underline-offset-4" style={{ color: primaryColor }}>
                        {useRecovery ? t('Use a code from the app instead') : t('Lost your phone? Use a recovery code')}
                    </button>
                </p>
            </form>
        </AuthLayout>
    );
}
