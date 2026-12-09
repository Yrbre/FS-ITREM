import { Head, useForm, usePage } from "@inertiajs/react";
import { Eye, EyeOff } from "lucide-react";
import { useState, type FormEvent } from "react";
import Button from "@/Components/Button";
import Field from "@/Components/Field";
import Input from "@/Components/Input";

export default function Login() {
    const { flash } = usePage().props;
    const form = useForm({ login: "", password: "", remember: false });
    const [showPassword, setShowPassword] = useState(false);

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(route("login.store"), {
            onFinish: () => form.reset("password"),
        });
    };

    return (
        <>
            <Head title="Masuk" />

            {flash.error && (
                <p
                    role="alert"
                    className="mt-6 rounded-ctrl bg-danger-bg px-4 py-3 text-body text-danger-fg"
                >
                    {flash.error}
                </p>
            )}

            <form onSubmit={submit} className="mt-8 flex flex-col gap-5">
                <Field label="NIK" error={form.errors.login}>
                    {(c) => (
                        <Input
                            {...c}
                            type="text"
                            name="login"
                            autoComplete="username"
                            autoCapitalize="none"
                            spellCheck={false}
                            placeholder="Masukkan NIK"
                            autoFocus
                            required
                            value={form.data.login}
                            onChange={(e) =>
                                form.setData("login", e.target.value)
                            }
                        />
                    )}
                </Field>

                <Field label="Password" error={form.errors.password}>
                    {(c) => (
                        <div className="relative">
                            <Input
                                {...c}
                                type={showPassword ? "text" : "password"}
                                name="password"
                                autoComplete="current-password"
                                placeholder="Masukkan password"
                                required
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData("password", e.target.value)
                                }
                                className="pr-12"
                            />
                            <button
                                type="button"
                                onClick={() => setShowPassword((v) => !v)}
                                aria-label={
                                    showPassword
                                        ? "Sembunyikan password"
                                        : "Tampilkan password"
                                }
                                aria-pressed={showPassword}
                                className="absolute inset-y-0 right-0 flex w-12 cursor-pointer items-center justify-center rounded-r-ctrl text-muted transition-colors hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                            >
                                {showPassword ? (
                                    <EyeOff className="size-5" aria-hidden />
                                ) : (
                                    <Eye className="size-5" aria-hidden />
                                )}
                            </button>
                        </div>
                    )}
                </Field>

                <label className="flex w-fit cursor-pointer items-center gap-3 text-body text-ink-2">
                    <input
                        type="checkbox"
                        name="remember"
                        checked={form.data.remember}
                        onChange={(e) =>
                            form.setData("remember", e.target.checked)
                        }
                        className="size-5 cursor-pointer rounded accent-ink"
                    />
                    Ingat saya
                </label>

                <Button
                    type="submit"
                    disabled={form.processing}
                    className="mt-2 w-full"
                >
                    {form.processing ? "Memproses…" : "Masuk"}
                </Button>
            </form>
        </>
    );
}
