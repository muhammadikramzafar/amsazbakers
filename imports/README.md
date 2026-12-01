# Content Import Templates

CSV templates for bulk-filling site content: categories, products, blog posts, and recipes.
These are **templates only** — there is no automated importer yet. Fill them in, drop the
matching images in the folders below, and we can build the import step (artisan command or
admin upload) once the data is ready.

## Folder layout

```
imports/
├── csv-templates/
│   ├── categories.csv
│   ├── products.csv
│   ├── blogs.csv
│   └── recipes.csv
└── images/
    ├── categories/   <- put category image files here
    ├── products/      <- put product image + gallery files here
    ├── blogs/         <- put blog featured/gallery image files here
    └── recipes/       <- put recipe featured/gallery image files here
```

Each CSV has one or more `*_filename` columns — put the **exact filename** (e.g.
`kaju-katli.jpg`) of the image you've placed in the matching `imports/images/<type>/` folder.
Don't include folder paths, just the filename.

## Column notes

- **`slug`**: URL-safe identifier, must be unique per table (lowercase, hyphens, no spaces).
  Leave blank and it can be auto-generated from the name/title later, but filling it in now
  avoids surprises.
- **`*_slug` reference columns** (`parent_slug`, `category_slug`, `subcategory_slug`): refer to
  the `slug` of an existing/other row in this batch — this is how rows link to their parent
  category, blog category, or recipe category.
- **`gallery_filenames`**: multiple filenames separated by `|` (pipe), e.g.
  `photo1.jpg|photo2.jpg|photo3.jpg`. Leave blank if there's no extra gallery.
- **`ingredients` / `instructions`** (recipes.csv): one item/step per entry, separated by `|`.
  Each `|`-separated piece becomes its own line on the recipe page.
- **`tags`** (blogs.csv): multiple tag names separated by `|`, e.g. `Baking|Pastry`.
- Boolean columns (`is_active`, `is_featured`, `is_bestseller`, `is_seasonal`, `is_available`,
  `is_published`) use `1` for yes / `0` for no.
- `status` (blogs.csv) is either `draft` or `published`.
- `difficulty` (recipes.csv) is `easy`, `medium`, or `hard`.
- Existing category slugs already used on the live site (for reference when filling
  `category_slug` / `parent_slug`):
  - **Product categories**: sweets, pizza, snacks, dairy, coffee-tea, juices, shakes,
    ice-cream, salad-chaat, fried-items, fast-food, deals, bakery, cakes, pastries, beverages
  - **Blog categories**: baking-tips, our-recipes, sweet-stories, behind-the-scenes
  - **Recipe categories**: breads-doughs, cakes-pastries, pakistani-sweets, beverages,
    savoury-bakes

Add new categories via `categories.csv` (products) or by extending `blogs.csv`/`recipes.csv`'s
category reference lists — just make sure the `slug` you invent doesn't collide with an
existing one above.

## Next step

When the CSVs are filled in and images are in place, ask to have them imported — an artisan
command will read each CSV, copy the referenced images into `storage/app/public/...`, and
create/update the database records.
