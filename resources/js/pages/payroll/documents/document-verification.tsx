export default function DocumentVerification({ qrUrl }: { qrUrl: string }) {
    return (
        <section className="document-verification flex w-fit max-w-full items-center gap-3 rounded-lg border border-black/15 bg-white px-3 py-2">
            <img
                src={qrUrl}
                alt="Código QR de verificación del documento"
                className="size-16 shrink-0 bg-white p-1"
            />
            <div>
                <h2 className="text-[10px] font-semibold tracking-wide uppercase">
                    Verificación documental
                </h2>
                <p className="mt-1 text-[10px] leading-relaxed text-slate-700">
                    Escanee para verificar el documento.
                </p>
            </div>
        </section>
    );
}
