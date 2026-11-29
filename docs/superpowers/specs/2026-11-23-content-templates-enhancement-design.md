# Content Templates Enhancement Design

## Overview
Enhance the Smart Content Templates page with hierarchical alphabetical sorting and export/import functionality.

## Requirements

### 1. Hierarchical Alphabetical Sorting
- Display product categories in hierarchical order (parent categories first)
- Within each hierarchy level, sort alphabetically (Arabic alphabetical order)
- Subcategories appear under their parent category
- Visual indentation to show hierarchy depth

### 2. Export/Import Functionality
Located in the Content Templates page (woo-ai-content-templates):

**Export Options:**
- **Export All Templates**: Download JSON file with all category templates
- **Export Single Category Template**: Button per row to export that category's template

**Import Options:**
- **Import All Templates**: Upload JSON file to replace/update all templates
- **Import Single Category Template**: Upload JSON to import template for one category

## Technical Design

### Data Structure for Export/Import
```json
{
  "version": "1.0",
  "exported_at": "2026-11-23T10:00:00Z",
  "templates": {
    "123": {
      "category_id": 123,
      "category_name": "Electronics",
      "rules": "AI prompt rules...",
      "max_words": 300
    }
  }
}
```

### Sorting Algorithm
1. Get all categories with parent relationships
2. Build tree structure
3. Sort children alphabetically at each level
4. Flatten with depth indicator for display

### UI Changes
- Add "Export All" button above table
- Add "Export" button per row (next to Save)
- Add "Import" button above table with file input
- Add "Import" button per row for single template import

### AJAX Handlers
- `woo_ai_export_templates` - Export all or single
- `woo_ai_import_templates` - Import all or single

## Implementation Approach
Modify `includes/content-templates.php`:
1. Update `render_page()` with new UI and sorting
2. Add `export_templates()` AJAX handler
3. Add `import_templates()` AJAX handler
4. Add helper functions for hierarchical sorting

## Security
- Nonce verification for all AJAX actions
- Capability check (`manage_options`)
- Input sanitization on import