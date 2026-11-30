-- =====================================================
-- Al-Ahd-Platform: إضافة مواد المستوى الثالث
-- نسخة آمنة للحفظ على GitHub وإعادة التشغيل عند الحاجة
--
-- ملاحظات:
-- 1) يضيف المواد الناقصة فقط، ولا يكرر المواد الموجودة.
-- 2) لا يحذف أو يعدّل أي مواد موجودة مسبقاً.
-- 3) يتجاهل البرنامج التجريبي الذي يبدأ اسمه بـ [تجريبي].
-- 4) ملف PDF يبقى مخفياً إلى أن تضعي رابطه الحقيقي.
-- =====================================================

do $$
declare
  v_program uuid;
  v_level   uuid;
begin
  -- تحديد المستوى الثالث في البرنامج الحقيقي (وليس التجريبي)
  select pl.id, pl.program_id
    into v_level, v_program
  from public.program_levels pl
  join public.cultural_programs p on p.id = pl.program_id
  where pl.level_number = 3
    and p.title not like '[تجريبي]%'
  order by pl.created_at
  limit 1;

  if v_level is null then
    raise exception 'المستوى الثالث غير موجود في البرنامج الحقيقي. أنشئيه أولاً ثم شغّلي هذا الملف.';
  end if;

  -- إضافة المحاضرات الثلاث إذا لم تكن موجودة
  insert into public.materials
    (program_id, level_id, title, description, material_type, external_url, is_published)
  select
    v_program, v_level, new_material.title, new_material.description,
    new_material.material_type, new_material.external_url, new_material.is_published
  from (
    values
      ('المحاضرة الأولى',
       'محاضرة المستوى الثالث: أسئلة الحياة اليومية ودورنا كطلاب.',
       'video',
       'https://www.youtube.com/watch?v=INUKb-mPiK4',
       true),
      ('المحاضرة الثانية',
       'محاضرة المستوى الثالث: أسئلة الحياة اليومية ودورنا كطلاب.',
       'video',
       'https://www.youtube.com/watch?v=T9Ht2ivcFW4',
       true),
      ('المحاضرة الثالثة',
       'محاضرة المستوى الثالث: أسئلة الحياة اليومية ودورنا كطلاب.',
       'video',
       'https://www.youtube.com/watch?v=fsOfAY4WR3o',
       true)
  ) as new_material(title, description, material_type, external_url, is_published)
  where not exists (
    select 1
    from public.materials existing
    where existing.level_id = v_level
      and existing.title = new_material.title
  );

  -- إضافة المادة المقروءة إذا لم تكن موجودة، وتبقى مخفية لحين وضع رابطها الحقيقي
  insert into public.materials
    (program_id, level_id, title, description, material_type, external_url, is_published)
  select
    v_program,
    v_level,
    'المادة المقروءة: طوفان الأقصى، سياقات ومآلات',
    'المادة المقروءة للمستوى الثالث.',
    'pdf',
    'ضعي-رابط-الملف-هون',
    false
  where not exists (
    select 1
    from public.materials existing
    where existing.level_id = v_level
      and existing.title = 'المادة المقروءة: طوفان الأقصى، سياقات ومآلات'
  );

  raise notice 'تم فحص مواد المستوى الثالث وإضافة أي مواد ناقصة فقط.';
end $$;


-- =====================================================
-- بعد رفع ملف PDF ووضع رابطه الحقيقي:
-- استبدلي الرابط أدناه برابط الملف، ثم أزيلي التعليقات عن الاستعلام.
-- =====================================================
-- update public.materials
-- set external_url = 'https://drive.google.com/...',
--     is_published = true
-- where material_type = 'pdf'
--   and title = 'المادة المقروءة: طوفان الأقصى، سياقات ومآلات';


-- =====================================================
-- فحص المواد الموجودة في المستوى الثالث (للقراءة فقط)
-- =====================================================
select
  p.title as program,
  m.title,
  m.material_type,
  m.is_published,
  l.level_number
from public.materials m
join public.program_levels l on l.id = m.level_id
join public.cultural_programs p on p.id = m.program_id
where l.level_number = 3
order by m.created_at;
