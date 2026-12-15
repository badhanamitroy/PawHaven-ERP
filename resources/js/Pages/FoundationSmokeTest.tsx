import { useState } from 'react';
import {
    Button,
    Dropdown,
    Heading,
    Modal,
    TextInput,
    Toast,
    UserAvatar,
} from '@/Components';
import { FoundationLayout } from '@/Layouts/FoundationLayout';

interface SmokeTestProps {
    environment: string;
    stack: {
        laravel: string;
        inertia: string;
        react: string;
    };
}

export default function FoundationSmokeTest({ environment, stack }: SmokeTestProps) {
    const [petName, setPetName] = useState('Milo');
    const [petError, setPetError] = useState<string | null>(null);
    const [modalOpen, setModalOpen] = useState(false);
    const [selectedAction, setSelectedAction] = useState('Ready');
    const [toastMessage, setToastMessage] = useState<string | null>(null);

    function handleValidate() {
        if (petName.trim().length < 2) {
            setPetError('Pet name must be at least 2 characters.');
            setToastMessage(null);
            return;
        }
        setPetError(null);
        setToastMessage(`Validated "${petName.trim()}" using React 19 + Inertia v3.`);
    }

    return (
        <FoundationLayout
            title="Foundation Smoke Test"
            description="Isolated React, TypeScript, and Inertia.js foundation verification page."
        >
            <div className="space-y-6">
                <section className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <Heading level={1}>React + TypeScript + Inertia Foundation</Heading>
                            <p className="mt-1.5 text-sm text-[#69736b]">
                                Isolated Phase A verification surface ({environment} environment).
                            </p>
                        </div>
                        <div className="flex items-center gap-3">
                            <UserAvatar name="PawHaven Guest" size="md" />
                            <Dropdown
                                label={`Action: ${selectedAction}`}
                                options={[
                                    {
                                        id: 'ready',
                                        label: 'Mark Ready',
                                        onSelect: () => setSelectedAction('Ready'),
                                    },
                                    {
                                        id: 'preview',
                                        label: 'Open Modal',
                                        onSelect: () => setModalOpen(true),
                                    },
                                ]}
                            />
                        </div>
                    </div>

                    <div className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="rounded-xl border border-[#e3e8e2] bg-[#faf8f2] p-3.5">
                            <p className="text-xs font-medium text-[#69736b]">Backend</p>
                            <p className="mt-1 text-sm font-semibold text-[#173f32]">
                                Laravel {stack.laravel}
                            </p>
                        </div>
                        <div className="rounded-xl border border-[#e3e8e2] bg-[#faf8f2] p-3.5">
                            <p className="text-xs font-medium text-[#69736b]">Bridge</p>
                            <p className="mt-1 text-sm font-semibold text-[#173f32]">
                                Inertia {stack.inertia}
                            </p>
                        </div>
                        <div className="rounded-xl border border-[#e3e8e2] bg-[#faf8f2] p-3.5">
                            <p className="text-xs font-medium text-[#69736b]">UI Runtime</p>
                            <p className="mt-1 text-sm font-semibold text-[#173f32]">
                                {stack.react}
                            </p>
                        </div>
                    </div>
                </section>

                {toastMessage && (
                    <Toast
                        tone="success"
                        title="Foundation Verified"
                        message={toastMessage}
                        onDismiss={() => setToastMessage(null)}
                    />
                )}

                <section className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6">
                    <Heading level={2}>Primitive Controls Check</Heading>
                    <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <TextInput
                            label="Sample Pet Name"
                            value={petName}
                            onChange={(event) => setPetName(event.target.value)}
                            error={petError}
                            hint="Type fewer than 2 characters to test FieldError."
                        />
                        <div className="flex flex-wrap items-end gap-2.5">
                            <Button variant="primary" onClick={handleValidate}>
                                Validate Input
                            </Button>
                            <Button variant="coral" onClick={() => setModalOpen(true)}>
                                Open Modal
                            </Button>
                            <Button
                                variant="secondary"
                                onClick={() => {
                                    setPetName('Milo');
                                    setPetError(null);
                                    setToastMessage(null);
                                }}
                            >
                                Reset
                            </Button>
                        </div>
                    </div>
                </section>
            </div>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title="Headless UI Dialog Check"
                description="Accessible modal primitive with Escape key and backdrop dismissal."
            >
                <p className="text-sm text-[#202820]">
                    Current sample pet name: <strong className="text-[#173f32]">{petName}</strong>
                </p>
                <div className="mt-5 flex justify-end gap-2">
                    <Button variant="ghost" onClick={() => setModalOpen(false)}>
                        Close
                    </Button>
                    <Button
                        variant="primary"
                        onClick={() => {
                            setModalOpen(false);
                            setToastMessage('Modal confirmed cleanly.');
                        }}
                    >
                        Confirm
                    </Button>
                </div>
            </Modal>
        </FoundationLayout>
    );
}
