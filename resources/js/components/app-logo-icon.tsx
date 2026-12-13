import type { ImgHTMLAttributes } from 'react';

export default function AppLogoIcon(
    props: ImgHTMLAttributes<HTMLImageElement>,
) {
    return (
        <img
            src="/images/payroll/chacao-logo.png"
            alt="Alcaldía de Chacao"
            {...props}
        />
    );
}
