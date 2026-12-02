import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { router, usePage } from '@inertiajs/react';
import { PenLine, Trash2, Upload } from 'lucide-react';
import { useRef } from 'react';

declare const route: any;

/**
 * A person's own signature, printed on requisitions and other documents they
 * approve, in every company they belong to.
 */
export default function SignatureSection({ signature }: { signature: { url: string } | null }) {
    const input = useRef<HTMLInputElement>(null);
    const error = usePage<{ errors: Record<string, string> }>().props.errors?.signature;

    const upload = (file: File | null) => {
        if (!file) return;
        router.post(
            route('profile.signature.store'),
            { signature: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => {
                    if (input.current) input.current.value = '';
                },
            },
        );
    };

    return (
        <Card className="shadow-sm">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                    <PenLine className="h-5 w-5" /> My signature
                </CardTitle>
                <CardDescription>
                    Upload a picture of your signature once. It is printed on requisitions and other documents when you approve them, so you never
                    have to sign on screen. Sign on white paper, take a clear photo or scan, and crop it close (PNG or JPG, up to 1 MB). Only you can
                    see it here.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="flex h-28 items-center justify-center rounded-md border border-dashed bg-white p-2">
                    {signature ? (
                        <img src={signature.url} alt="Your signature" className="max-h-24 max-w-full object-contain" />
                    ) : (
                        <span className="text-muted-foreground text-sm">No signature yet. Documents you approve show your name only.</span>
                    )}
                </div>
                {error && <p className="text-destructive text-sm">{error}</p>}
                <input
                    ref={input}
                    type="file"
                    accept="image/png,image/jpeg"
                    className="hidden"
                    onChange={(e) => upload(e.target.files?.[0] ?? null)}
                />
                <div className="flex flex-wrap gap-2">
                    <Button type="button" onClick={() => input.current?.click()}>
                        <Upload className="mr-1 h-4 w-4" /> {signature ? 'Replace signature' : 'Upload signature'}
                    </Button>
                    {signature && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.delete(route('profile.signature.destroy'), { preserveScroll: true })}
                        >
                            <Trash2 className="mr-1 h-4 w-4" /> Remove
                        </Button>
                    )}
                </div>
                <p className="text-muted-foreground text-xs">
                    Documents already approved keep the signature they were signed with. If your company set up a signature for you under Signatories,
                    that one is used for that company.
                </p>
            </CardContent>
        </Card>
    );
}
