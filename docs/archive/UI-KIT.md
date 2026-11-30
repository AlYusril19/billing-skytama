> **Arsip.** Catatan tahap awal proyek; sebagian sudah tidak sesuai kode. Panduan terkini: [README.md](../README.md).

# Card

## Component

```blade
<x-card
    title="Customer">

    ....

</x-card>
```

Support:

- Title
- Subtitle
- Footer Slot

---

# Input

```blade
<x-form.input
    name="name"
    label="Nama Customer"/>
```

Support:

- old()
- validation
- required
- merge attribute

## Alert Component

Digunakan untuk menampilkan flash message dari session.

Mendukung:

- success
- error
- warning
- info