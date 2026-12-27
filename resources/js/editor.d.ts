interface Window {
    AnsletForms: {
        setError(field: HTMLElement, message: string): void;
        focusFirst(field: HTMLElement): void;
    };
}

interface HTMLTextAreaElement {
    ansletEditor?: {
        read(): string;
        focus(): void;
        clear(): void;
        validationMessage(value?: string): string;
        cursor(): {
            before: string;
            after: string;
            replace(length: number, text: string): void;
        } | undefined;
    };
}
