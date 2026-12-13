import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { loginContent } from '@/pages/auth/content';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <AuthLayout>
            <Head title="Iniciar sesión" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-5">
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    autoComplete="email"
                                    placeholder="nombre@empresa.com"
                                    className="h-11 text-sm shadow-none"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Contraseña</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    placeholder="Ingresa tu contraseña"
                                    className="h-11 text-sm shadow-none"
                                />
                                <InputError message={errors.password} />
                                {canResetPassword && (
                                    <div className="flex justify-end">
                                        <TextLink
                                            href={request()}
                                            className="text-[13px] text-primary"
                                        >
                                            {loginContent.forgotPasswordLabel}
                                        </TextLink>
                                    </div>
                                )}
                            </div>

                            <div className="flex items-center gap-2.5">
                                <Checkbox id="remember" name="remember" />
                                <Label htmlFor="remember">
                                    {loginContent.rememberLabel}
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                className="h-11 w-full"
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing
                                    ? 'Ingresando…'
                                    : loginContent.primaryActionLabel}
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </AuthLayout>
    );
}
