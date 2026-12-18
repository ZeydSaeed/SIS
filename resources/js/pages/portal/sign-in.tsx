import { Form } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/i18n';
import PortalLayout, { type PortalInfo } from '@/layouts/portal-layout';

type Props = {
    portal: PortalInfo;
    open: boolean;
    rememberDays: number;
    notice?: string | null;
    /** PD-040: the group this link is restricted to, and its query (kept on the form). */
    scopeLabel?: string | null;
    scopeQuery?: string;
};

/**
 * «البوابات الأكاديمية» sign-in (PD-038): the ID code alone — any case, with or without the dash, Arabic digits
 * accepted (the server normalises). «تذكّر هذا الجهاز» only when the school allows it, never ticked by default.
 */
export default function PortalSignIn({ portal, open, rememberDays, notice, scopeLabel = null, scopeQuery = '' }: Props) {
    const p = t().portal;
    const s = p.signIn;

    return (
        <PortalLayout portal={portal} title={p.kinds[portal.kind]}>
            <section className="mx-auto w-full max-w-sm rounded-lg border border-(--sis-mist)/40 bg-white p-5 shadow-sm sm:p-6">
                <div className="mb-5 flex flex-col items-center gap-2 text-center">
                    <span className="flex size-12 items-center justify-center rounded-full bg-(--sis-steel) text-white">
                        <KeyRound className="size-6" aria-hidden />
                    </span>
                    <h1 className="text-lg font-semibold">{s.titles[portal.kind]}</h1>
                    <p className="text-sm text-(--sis-steel)">{s.description}</p>
                    {scopeLabel ? (
                        <p className="rounded-full bg-(--sis-pearl) px-3 py-1 text-xs font-medium text-(--sis-oxford)">
                            {t().portalTeacher.links.scope} {scopeLabel}
                        </p>
                    ) : null}
                </div>

                {notice === 'portal.code_changed' ? (
                    <p role="status" className="mb-4 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
                        {s.codeChanged}
                    </p>
                ) : null}

                {open ? (
                    <Form action={`${portal.path}${scopeQuery}`} method="post" className="flex flex-col gap-5" resetOnError={['code']}>
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="code">{s.code}</Label>
                                    <Input
                                        id="code"
                                        name="code"
                                        type="password"
                                        required
                                        autoFocus
                                        autoComplete="off"
                                        autoCapitalize="characters"
                                        spellCheck={false}
                                        placeholder="XXXX-XXXX"
                                        dir="ltr"
                                        className="h-12 text-center text-lg tracking-widest"
                                        maxLength={64}
                                    />
                                    <InputError message={errors.code} />
                                </div>

                                {rememberDays > 0 ? (
                                    <div className="grid gap-1">
                                        <div className="flex items-center gap-3">
                                            <Checkbox id="remember" name="remember" value="1" />
                                            <Label htmlFor="remember" className="leading-snug">
                                                {s.remember(rememberDays)}
                                            </Label>
                                        </div>
                                        <p className="ps-7 text-xs text-(--sis-steel)">{s.rememberHint}</p>
                                    </div>
                                ) : null}

                                <Button type="submit" className="h-12 w-full text-base" disabled={processing}>
                                    {processing ? <Spinner /> : null}
                                    {s.submit}
                                </Button>
                            </>
                        )}
                    </Form>
                ) : (
                    <p role="alert" className="rounded-md bg-(--sis-pearl) p-4 text-center text-sm">
                        {s.closed[portal.kind]}
                    </p>
                )}
            </section>
        </PortalLayout>
    );
}
