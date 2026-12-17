// Website text and contact details. Edit here; the pages read everything from this file.

export const SITE = {
  name: 'The Corporate Canvas',
  tagline: 'Your Perfect Workspace',
  phone: '+91 97178 14029',
  phoneHref: 'tel:+919717814029',
  whatsapp: '919717814029', // country code + number, no spaces
  email: 'info@thecorporatecanvas.com',
  address: 'A-24, Ground Floor, Sector 16, Noida 201301',
  addressNote: 'A short walk from the metro',
  mapsQuery: 'A-24, Sector 16, Noida 201301',
  founder: 'Rahul Dixit',
  locations: [
    'A1, Fourth Floor, Sector 9, Noida 201301',
    'A-24, Sector 16, Noida 201301',
    'A-22, Sector 16, Noida 201301',
    'A-12-13, Sector 16, Noida 201301',
    'B-32, Sector 2, Noida 201301',
  ],
};

export const FEATURES = [
  ['Private cabins', 'Your own closed cabin for focused, uninterrupted work.'],
  ['Meeting rooms', 'Modern rooms for client meetings, reviews and presentations.'],
  ['Quality furniture', 'Spacious desks and ergonomic chairs your team will like sitting in.'],
  ['Budget friendly', 'Fair, transparent pricing without cutting corners on quality.'],
  ['Cafeteria', 'Somewhere to take a break, eat together and reset.'],
  ['Prime location', 'Close to the metro, with plenty of places to eat nearby.'],
];

export const AMENITIES = [
  'Ergonomic furniture', 'Meeting rooms', 'Reception', 'Kitchen & cafeteria', 'Cleaning & maintenance',
  '24×7 secure access', 'Air conditioning', 'Electricity & water', 'On-site parking', 'Lift',
];

export const WHY_US = [
  ['Flexibility', 'Office sizes and layouts for freelancers, startups and established companies.'],
  ['Fully furnished', 'Ready on day one: furniture, internet-ready desks and the everyday essentials.'],
  ['Room to grow', 'Move to a bigger office, or a smaller one, as your team changes.'],
  ['Everything nearby', 'Parking, cafeterias and places to eat right around you.'],
];

export const SPACE_LABEL = {
  private_office: 'Private office',
  cabin: 'Private cabin',
  coworking: 'Coworking seats',
  meeting_room: 'Meeting room',
  floor: 'Full floor',
};

export const FURNISHING_LABEL = { furnished: 'Fully furnished', warm_shell: 'Warm shell', bare_shell: 'Bare shell' };

export const waLink = (text) => `https://wa.me/${SITE.whatsapp}?text=${encodeURIComponent(text)}`;
export const mapsLink = (q = SITE.mapsQuery) => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(q)}`;
export const mapsEmbed = (q = SITE.mapsQuery) => `https://www.google.com/maps?q=${encodeURIComponent(q)}&output=embed`;
export const sqft = (n) => `${Number(n || 0).toLocaleString('en-IN')} sq ft`;

/** The branded rent agreement generator (a static page in frontend/public). */
export const GENERATOR_URL = '/rent-agreement-generator.html';
