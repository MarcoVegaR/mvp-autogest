export default function DocumentVerification({ qrUrl }: { qrUrl: string }) {
    return (
        <figure className="document-verification flex w-fit shrink-0 flex-col items-center bg-white text-center">
            <img
                src={qrUrl}
                alt="Código QR de verificación del documento"
                width={112}
                height={112}
                className="size-28 shrink-0 bg-white print:size-[1.1in]"
            />
            <figcaption className="text-[9px] font-semibold tracking-[0.12em] text-slate-700 uppercase">
                Verificación documental
            </figcaption>
        </figure>
    );
}
