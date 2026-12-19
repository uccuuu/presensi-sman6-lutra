import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';

export default function AuthLayout({
    title = '',
    description = '',
    illustration = false,
    children,
}: {
    title?: string;
    description?: string;
    illustration?: boolean;
    children: React.ReactNode;
}) {
    return (
        <AuthLayoutTemplate
            title={title}
            description={description}
            illustration={illustration}
        >
            {children}
        </AuthLayoutTemplate>
    );
}
