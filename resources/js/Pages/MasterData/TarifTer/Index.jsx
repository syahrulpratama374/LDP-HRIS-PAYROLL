import React, { useEffect, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import TableToolbar, { FilterSelect } from '@/Components/TableToolbar';
import Pagination from '@/Components/Pagination';
import InputRupiah from "@/Components/InputRupiah";
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import DangerButton from '@/Components/DangerButton';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import formatRupiah from '@/Utils/formatRupiah';

export default function Index({
    tarifs,
    filters = {},
    brutoDicari = null,
    pilihanPerHalaman = [25, 50, 100],
    kategoris = ['A', 'B', 'C'],
}) {
    const daftar = tarifs?.data ?? [];
    const adaFilterAktif = Boolean(filters.search || filters.kategori);

    // Kirim parameter ke server; parameter kosong dibuang. Setiap perubahan filter kembali ke halaman 1.
    const muatUlang = (perubahan) => {
        const params = { ...filters, ...perubahan };
        if (Number(params.per_page) === pilihanPerHalaman[0]) delete params.per_page;
        Object.keys(params).forEach((k) => {
            if (params[k] === '' || params[k] === null || params[k] === undefined) {
                delete params[k];
            }
        });

        router.get(route('tarif-ter.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    // Jika halaman saat ini melebihi halaman terakhir (mis. setelah hapus), pindah ke halaman terakhir
    useEffect(() => {
        if (tarifs && daftar.length === 0 && tarifs.current_page > tarifs.last_page) {
            muatUlang({ page: tarifs.last_page });
        }
    }, [tarifs?.current_page, tarifs?.last_page, daftar.length]); // eslint-disable-line react-hooks/exhaustive-deps

    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isEditMode, setIsEditMode] = useState(false);
    const [editId, setEditId] = useState(null);

    const { data, setData, post, put, delete: destroy, processing, errors, reset, clearErrors } = useForm({
        kategori: 'A',
        batas_bawah: '',
        batas_atas: '',
        tarif: '',
    });

    const openModal = (tarif = null) => {
        clearErrors();
        if (tarif) {
            setIsEditMode(true);
            setEditId(tarif.id);
            setData({
                kategori: tarif.kategori,
                batas_bawah: tarif.batas_bawah,
                batas_atas: tarif.batas_atas ?? '',
                tarif: tarif.tarif,
            });
        } else {
            setIsEditMode(false);
            setEditId(null);
            reset();
        }
        setIsModalOpen(true);
    };

    const closeModal = () => {
        setIsModalOpen(false);
        reset();
        clearErrors();
    };

    const submit = (e) => {
        e.preventDefault();
        if (isEditMode) {
            put(route('tarif-ter.update', editId), { onSuccess: () => closeModal() });
        } else {
            post(route('tarif-ter.store'), { onSuccess: () => closeModal() });
        }
    };

    const handleDelete = (id) => {
        if (confirm('Yakin ingin menghapus baris tarif ini?')) {
            destroy(route('tarif-ter.destroy', id));
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="font-semibold text-xl text-gray-800 leading-tight">Master Data - Tarif TER</h2>}>
            <Head title="Master Tarif TER" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                        <div className="flex flex-wrap justify-between items-center gap-3 mb-4">
                            <h3 className="text-lg font-bold text-gray-700">Tarif Efektif Rata-rata (PP 58/2023)</h3>
                            <PrimaryButton onClick={() => openModal()}>+ Tambah Tarif</PrimaryButton>
                        </div>

                        <TableToolbar
                            search={filters.search ?? ''}
                            onSearch={(search) => muatUlang({ search })}
                            searchPlaceholder="Cari bruto bulanan, mis. 5000000"
                            hasActiveFilters={adaFilterAktif}
                            onReset={() => muatUlang({ search: '', kategori: '' })}
                        >
                            <FilterSelect
                                label="Kategori TER"
                                placeholder="Semua kategori"
                                value={filters.kategori ?? ''}
                                onChange={(kategori) => muatUlang({ kategori })}
                                options={kategoris.map((k) => ({ value: k, label: `Kategori ${k}` }))}
                            />
                        </TableToolbar>

                        {brutoDicari !== null && (
                            <p className="mb-3 rounded-md border border-indigo-100 bg-indigo-50 px-3 py-2 text-sm text-indigo-800">
                                Menampilkan baris tarif yang berlaku untuk bruto bulanan{' '}
                                <span className="font-semibold">{formatRupiah(brutoDicari)}</span> di setiap kategori.
                            </p>
                        )}

                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-left text-gray-500 border">
                                <thead className="text-xs text-gray-700 uppercase bg-gray-100 border-b">
                                    <tr>
                                        <th className="px-6 py-3 border-r text-center">Kategori</th>
                                        <th className="px-6 py-3 border-r text-right">Bruto Bulanan Dari</th>
                                        <th className="px-6 py-3 border-r text-right">Sampai</th>
                                        <th className="px-6 py-3 border-r text-right">Tarif (%)</th>
                                        <th className="px-6 py-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {daftar.length > 0 ? (
                                        daftar.map((t) => (
                                            <tr key={t.id} className="bg-white border-b hover:bg-gray-50">
                                                <td className="px-6 py-4 border-r text-center font-bold text-gray-900">{t.kategori}</td>
                                                <td className="px-6 py-4 border-r text-right">{formatRupiah(t.batas_bawah)}</td>
                                                <td className="px-6 py-4 border-r text-right">{t.batas_atas === null ? 'Tak terbatas' : formatRupiah(t.batas_atas)}</td>
                                                <td className="px-6 py-4 border-r text-right font-semibold text-green-700">{Number(t.tarif)}%</td>
                                                <td className="px-6 py-4 text-center space-x-2">
                                                    <SecondaryButton onClick={() => openModal(t)} className="!py-1 !px-2">Edit</SecondaryButton>
                                                    <DangerButton onClick={() => handleDelete(t.id)} className="!py-1 !px-2">Hapus</DangerButton>
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan="5" className="px-6 py-4 text-center text-gray-500">
                                                {adaFilterAktif ? (
                                                    <>
                                                        Tidak ada tarif TER yang cocok dengan pencarian atau filter.{' '}
                                                        <button
                                                            type="button"
                                                            onClick={() => muatUlang({ search: '', kategori: '' })}
                                                            className="font-semibold text-indigo-600 hover:underline"
                                                        >
                                                            Reset filter
                                                        </button>
                                                    </>
                                                ) : (
                                                    'Belum ada data tarif TER.'
                                                )}
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <Pagination
                            paginator={tarifs}
                            itemLabel="baris tarif"
                            perPageOptions={pilihanPerHalaman}
                            onPerPageChange={(per_page) => muatUlang({ per_page })}
                        />
                    </div>
                </div>
            </div>

            <Modal show={isModalOpen} onClose={closeModal}>
                <form onSubmit={submit} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 mb-4">{isEditMode ? 'Edit Tarif TER' : 'Tambah Tarif TER Baru'}</h2>
                    <div className="mb-4">
                        <InputLabel htmlFor="kategori" value="Kategori" />
                        <select id="kategori" value={data.kategori} onChange={(e) => setData('kategori', e.target.value)} className="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="A">A</option>
                            <option value="B">B</option>
                            <option value="C">C</option>
                        </select>
                        <InputError message={errors.kategori} className="mt-2" />
                    </div>
                    <div className="mb-4">
                        <InputLabel htmlFor="batas_bawah" value="Bruto Bulanan Dari (Rp)" />
                        <InputRupiah id="batas_bawah" value={data.batas_bawah} onChange={(v) => setData("batas_bawah", v)} wrapperClassName="mt-1" />
                        <InputError message={errors.batas_bawah} className="mt-2" />
                    </div>
                    <div className="mb-4">
                        <InputLabel htmlFor="batas_atas" value="Sampai (Rp) — kosongkan bila tak terbatas" />
                        <InputRupiah id="batas_atas" value={data.batas_atas} onChange={(v) => setData("batas_atas", v)} wrapperClassName="mt-1" />
                        <InputError message={errors.batas_atas} className="mt-2" />
                    </div>
                    <div className="mb-6">
                        <InputLabel htmlFor="tarif" value="Tarif (%)" />
                        <TextInput id="tarif" type="number" step="0.01" value={data.tarif} className="mt-1 block w-full" onChange={(e) => setData('tarif', e.target.value)} placeholder="Cth: 1.5" />
                        <InputError message={errors.tarif} className="mt-2" />
                    </div>
                    <div className="flex justify-end space-x-2">
                        <SecondaryButton onClick={closeModal}>Batal</SecondaryButton>
                        <PrimaryButton disabled={processing}>{processing ? 'Menyimpan...' : 'Simpan Data'}</PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
