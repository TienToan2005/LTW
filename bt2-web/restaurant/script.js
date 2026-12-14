/* ============================================================
   DATA
============================================================ */
const CATS = { breakfast:'Bữa sáng', lunch:'Bữa trưa', dinner:'Bữa tối', appetizers:'Khai vị', desserts:'Tráng miệng', cocktails:'Cocktails', combo: 'Combo Đặc Biệt', sides: 'Thức Ăn Kèm' };

const PRODUCTS = [
  {id:1,  name:'Súp Hành Tây Kiểu Pháp',         cat:'appetizers', price:120000, image:'https://images.unsplash.com/photo-1547592180-85f173990554?w=800', tag:'Truyền thống', desc:'Nước hầm xương bò thanh ngọt, hành tây caramel, phủ phô mai Gruyère nướng chảy.'},
  {id:2,  name:'Cá Hồi Tartare Bánh Mì Giòn',    cat:'appetizers', price:160000, image:'https://images.unsplash.com/photo-1533622597524-a1215e26c0a2?w=800', tag:null, desc:'Cá hồi Na Uy tươi thái lựu bóp chanh ngò, nụ tầm xuân, dùng kèm bánh mì nướng tỏi.'},
  {id:3,  name:'Bắp Cải Brussels Giòn Rụm',      cat:'appetizers', price:90000,  image:'https://media.suckhoecong.vn/thumb_x470x250/Images/Uploaded/Share/2016/10/12/11-cong-thuc-mon-ngon-tu-bap-cai-mini---mam-cai-brussels1476261076.jpg', tag:'Thuần chay', desc:'Chiên giòn 2 lần, rưới sốt ớt-siro phong, điểm xuyết hạnh nhân nướng.'},
  {id:4,  name:'Bánh Dẹt Mật Ong Cay',           cat:'appetizers', price:100000, image:'https://images.unsplash.com/photo-1513104890138-7c749659a591?w=800', tag:'Ăn chay', desc:'Phô mai ricotta đánh bông, mật ong cay, cỏ xạ hương, vỏ cam cháy.'},
  {id:5,  name:'Phô Mai Burrata Cà Chua Bi',     cat:'appetizers', price:140000, image:'https://images.unsplash.com/photo-1608897013039-887f21d8c804?w=800', tag:'Tươi mát', desc:'Phô mai Burrata béo ngậy, cà chua bi nướng chậm rưới dầu olive ép lạnh.'},

  {id:6,  name:'Bữa sáng kiểu Anh',              cat:'breakfast',  price:180000, image:'https://images.unsplash.com/photo-1533089860892-a7c6f0a88666?w=800', tag:'Kinh điển', desc:'Trứng ốp la, xúc xích, nấm nướng, cà chua, đậu hầm, và bánh mì đen.'},
  {id:7,  name:'Croissant Trứng Trần',           cat:'breakfast',  price:150000, image:'https://images.unsplash.com/photo-1608039829572-78524f79c4c7?w=800', tag:null, desc:'Bánh sừng bò nướng bơ, trứng trần lòng đào, cá hồi xông khói và sốt Hollandaise.'},
  {id:8,  name:'Bánh Crepe Pháp sốt quả mọng',   cat:'breakfast',  price:130000, image:'https://mia.vn/media/uploads/blog-du-lich/banh-crepe-phap-2-1747294301.jpg', tag:'Ăn chay', desc:'Bánh crepe mềm mịn phủ sốt việt quất, dâu tây và kem tươi vani.'},
  {id:9,  name:'Bánh Mì Nướng Bơ Tỏi Cà Chua',   cat:'breakfast',  price:120000, image:'https://cdn11.dienmaycholon.vn/filewebdmclnew/public/userupload/files/news/gia-dung/hoan-thanh(1).jpg', tag:'Lành mạnh', desc:'Bánh mì men tự nhiên nướng, phô mai feta đánh bông, cà chua bi nướng chậm.'},
  {id:10, name:'Pancake Siro Phong & Bourbon',   cat:'breakfast',  price:140000, image:'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQtKrs-TTZ14deVKONViyFt1n820sFHcud1YI7oQmHLLw&s=10', tag:null, desc:'Bánh pancake xếp lớp với hạt hồ đào tẩm đường và bơ siro phong ngọt ngào.'},

  {id:11, name:'Mì Ý Carbonara chuẩn vị Rome',   cat:'lunch',      price:160000, image:'https://images.unsplash.com/photo-1612874742237-6526221588e3?w=800', tag:'Bán chạy', desc:'Mì ống dai mềm, má lợn muối Guanciale, lòng đỏ trứng, phô mai Pecorino Romano.'},
  {id:12, name:'Salad Niçoise kiểu Pháp',        cat:'lunch',      price:140000, image:'https://cdn2.fptshop.com.vn/unsafe/salad_nicoise_5_080bcfcacb.png', tag:'Lành mạnh', desc:'Cá ngừ áp chảo, quả oliu đen, trứng luộc, khoai tây non và sốt mù tạt chanh.'},
  {id:13, name:'Sandwich Panini Gà Nướng',       cat:'lunch',      price:150000, image:'https://images.unsplash.com/photo-1528735602780-2552fd46c7af?w=800', tag:null, desc:'Bánh mì Ý ép giòn, ức gà nướng thảo mộc, phô mai Mozzarella chảy và xà lách rocket.'},
  {id:14, name:'Salad Bơ Dưa Chuột',             cat:'lunch',      price:110000, image:'https://images.unsplash.com/photo-1490645935967-10de6ba17061?w=800', tag:'Ăn chay', desc:'Dưa chuột cháy cạnh, bơ tươi, sốt dầu giấm cam chanh, rắc hạt nướng.'},
  {id:15, name:'Mì Ý Pesto Cải Xoăn (Kale)',     cat:'lunch',      price:135000, image:'https://images.unsplash.com/photo-1473093295043-cdd812d0e601?w=800', tag:'Nông trại', desc:'Mì ống trộn xốt Pesto từ lá cải xoăn tươi hái tại vườn, rắc hạt thông nướng.'},

  {id:16, name:'Bò Bít Tết Thăn Lưng (Ribeye)',  cat:'dinner',     price:450000, image:'https://images.unsplash.com/photo-1600891964092-4316c288032e?w=800', tag:"Bếp trưởng chọn", desc:'Thăn bò Úc ủ khô nướng than hồng, rưới bơ tỏi, kèm khoai tây nghiền.'},
  {id:17, name:'Sườn Cừu Nướng Thảo Mộc',        cat:'dinner',     price:520000, image:'https://haisanhoanglong.com/wp-content/uploads/2022/05/suon-cuu-nuong-chuan-nha-hang-5-sao-7-e1651721961607.jpg', tag:'Cao cấp', desc:'Sườn cừu non tẩm lá hương thảo, tỏi nướng, phục vụ kèm măng tây và sốt rượu vang đỏ.'},
  {id:18, name:'Ức Vịt Áp Chảo Sốt Cam',         cat:'dinner',     price:380000, image:'https://images.unsplash.com/photo-1632778149955-e80f8ceca2e8?w=800', tag:null, desc:'Ức vịt Pháp áp chảo da giòn, thịt hồng đào, rưới sốt cam mật ong chua ngọt.'},
  {id:19, name:'Cá Hồi Nướng Gỗ Tuyết Tùng',     cat:'dinner',     price:270000, image:'https://images.unsplash.com/photo-1485921325833-c519f76c4927?w=800', tag:null, desc:'Cá hồi phi lê sốt men phong-miso, chanh cháy cạnh, ăn kèm cơm farro bùi béo.'},
  {id:20, name:'Burger Bò Rừng Buffalo',         cat:'dinner',     price:180000, image:'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?w=800', tag:'Cay', desc:'Bò rừng ăn cỏ, phô mai gouda xông khói, sốt mật ong cay, vỏ bánh brioche.'},

  {id:21, name:'Tiramisu Truffles',              cat:'desserts',   price:110000, image:'https://images.unsplash.com/photo-1571115177098-24ec42ed204d?w=800', tag:'Đặc trưng', desc:'Bánh quy savoiardi thấm đẫm espresso và rượu rum, kẹp kem mascarpone béo ngậy.'},
  {id:22, name:'Crème Brûlée Vani Pháp',         cat:'desserts',   price:95000,  image:'https://storage.googleapis.com/onelife-public/blog.onelife.vn/2021/10/cach-lam-banh-creme-brulee-phap-banh-banh-ngot-783751962287.jpg', tag:null, desc:'Lớp kem trứng vani Madagascar mềm mịn, phủ trên là màng đường nâu khò lửa giòn tan.'},
  {id:23, name:'Bánh Táo Bơ Nâu Galette',        cat:'desserts',   price:90000,  image:'https://cdn2.fptshop.com.vn/unsafe/1920x0/filters:format(webp):quality(75)/Galette_25c6daeb75.jpg', tag:null, desc:'Vỏ bánh xốp mộc mạc, nhân táo bơ nâu, dùng kèm kem gelato vani.'},
  {id:24, name:'Kem Socola Đen Pot de Crème',    cat:'desserts',   price:80000,  image:'https://www.hoclambanhkem.vn/wp-content/uploads/2023/08/9272513_orig.jpg', tag:'Tươi mát', desc:'Socola đen 70%, béo ngậy, rắc thêm chút muối biển và vụn hạt phỉ.'},
  {id:25, name:'Panna Cotta Chanh Dây',          cat:'desserts',   price:85000,  image:'https://images.unsplash.com/photo-1488477181946-6428a0291777?w=800', tag:'Chua ngọt', desc:'Thạch kem Ý mềm tan thanh mát, rưới đẫm xốt chanh dây tươi chua ngọt tự nhiên.'},

  {id:26, name:'Classic Negroni',                cat:'cocktails',  price:160000, image:'https://images.unsplash.com/photo-1556679343-c7306c1976bc?w=800', tag:'Kinh điển', desc:'Gin, Campari, Sweet Vermouth - sự cân bằng hoàn hảo giữa đắng, ngọt và hương thảo mộc.'},
  {id:27, name:'Aperol Spritz',                  cat:'cocktails',  price:140000, image:'https://images.unsplash.com/photo-1560512823-829485b8bf24?w=800', tag:'Sảng khoái', desc:'Aperol, vang sủi Prosecco, soda và lát cam tươi - hương vị mùa hè nước Ý.'},
  {id:28, name:'Mojito Bạc Hà Truyền Thống',     cat:'cocktails',  price:120000, image:'https://images.unsplash.com/photo-1551538827-9c037cb4f32a?w=800', tag:null, desc:'Rum trắng, chanh tươi, lá bạc hà giã nhuyễn và soda mát lạnh.'},
  {id:29, name:'Sangria Cam Chanh',              cat:'cocktails',  price:110000, image:'https://images.unsplash.com/photo-1556881286-fc6915169721?w=800', tag:'Đặc trưng', desc:'Cam máu, vang trắng giòn, trái cây họ cam quýt mùa đông và chút hương thảo.'},
  {id:30, name:'Gin Tonic Hoa Hồng & Dưa Chuột', cat:'cocktails',  price:150000, image:'https://images.unsplash.com/photo-1563223771-5fe4038fbfc9?w=800', tag:'Botanical', desc:'Rượu Gin thực vật, nước tonic nêm nếm cùng siro hoa hồng và vài lát dưa chuột tươi.'},
  {id:31, name:'Japanese A5 Wagyu Striploin',    cat:'dinner',     price:1850000, image:'https://images.unsplash.com/photo-1558030006-450675393462?w=800', tag:'Thượng hạng', desc:'Thăn lưng bò Wagyu A5 Nhật Bản với vân mỡ cẩm thạch tuyệt đẹp, nướng than củi, kèm bơ chanh nấm đen Pháp.'},
  {id:32, name:'Australian Wagyu Tomahawk MB8/9',cat:'dinner',     price:2850000, image:'https://images.unsplash.com/photo-1594046243098-0fceea9d451e?w=800', tag:'Khẩu phần lớn', desc:'Tomahawk Wagyu Úc khò lửa tại bàn, phục vụ kèm sốt Chimichurri, sốt tiêu và tỏi nướng.'},
  
  {id:33, name:'Combo Signature Farm-to-Table',  cat:'combo',      price:1150000, image:'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTR6J-2c8XVUXG7kmuXrRPn7G5Rw5gf91ahezI_BFbeCXKwjlHYqZWFBb8&s=10', tag:'Cặp đôi', desc:'1 Súp hành tây, 1 Bò Ribeye nướng củi, 1 Măng tây nướng xốt Béarnaise, 2 ly Sangria.'},
  {id:34, name:'Combo The Wagyu Experience',     cat:'combo',      price:2800000, image:'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQG6NWIJXIs8-jk65aUEMwOfkyT7D_6Qb2NUMXPE-MNsYVdLMufhTF2GYZO&s=10', tag:'Thượng hạng', desc:'1 Cá hồi Tartare, 1 Japanese A5 Wagyu Striploin, 1 Nấm xào tỏi, 1 Tiramisu, 2 ly Vang đỏ.'},
  {id:44, name:'Premium Surf & Turf Combo',      cat:'combo',      price:920000, image:'https://media-cdn.tripadvisor.com/media/photo-s/17/2d/9d/4e/premium-surf-and-turf.jpg', tag:'Combo', desc:'Bò Wagyu áp chảo, Tôm Sú nướng, kèm Cải bó xôi xào tỏi sốt bơ Anchovy và Sốt Chimichurri đậm đà.'},
  

  {id:35, name:'Gan Ngỗng Pháp (Foie Gras 50g)', cat:'sides',      price:230000, image:'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQNC66ZhsVKR7iH8e0e5AYGtiHCAq6ccVp-HFZ9EO94LybdWMVfo9cmRVc&s=10', tag:'Thêm', desc:'Áp chảo cháy cạnh béo ngậy, sự lựa chọn hoàn hảo dùng kèm các món Steak.'},
  {id:36, name:'Tôm Sú Áp Chảo Nước Sốt',        cat:'sides',      price:70000,  image:'https://images.unsplash.com/photo-1565557623262-b51c2513a641?w=800', tag:'Thêm', desc:'Tôm sú tươi áp chảo bơ tỏi gọi kèm.'},
  {id:37, name:'Khoai Tây Chiên, sốt Aioli',     cat:'sides',      price:80000,  image:'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?w=800', tag:null, desc:'Khoai tây chiên vàng giòn rụm phục vụ kèm sốt bơ tỏi Aioli đậm đà.'},
  {id:38, name:'Cải Bó Xôi Xào Tỏi, Bơ Anchovy', cat:'sides',      price:80000,  image:'https://storage.googleapis.com/onelife-public/blog.onelife.vn/2021/11/cach-lam-cai-bo-xoi-xao-toi-mon-chinh-792055507918.jpg', tag:'Lành mạnh', desc:'Cải bó xôi tươi xào tỏi thơm lừng, điểm xuyết vị umami từ sốt bơ cá cơm.'},
  {id:39, name:'Măng Tây Nướng, Sốt Béarnaise',  cat:'sides',      price:140000, image:'https://blogger.googleusercontent.com/img/b/R29vZ2xl/AVvXsEischqhDGZ3B5hszE-dHVLzxy-p6OvY9IXA3rs51hluxCoPAE3cx6sx4I_p2RaKjfJrGbDkDzpFz2U2GZ1w57TjxiCuu9HnUSNYGR2J5rt-OUeSkf9mglALDZ73y-cDIgwz9pVZ_2toNMY/s1600/Filet+mignon+au+b%C3%A9arnaise+by+a+guy+who+cooks+1.jpg', tag:null, desc:'Măng tây xanh giòn ngọt nướng than củi, rưới sốt bơ trứng Béarnaise kiểu Pháp.'},
  {id:40, name:'Khoai Tây Nghiền Nấm Truffle',   cat:'sides',      price:220000, image:'https://48bistro.com.vn/wp-content/uploads/2025/10/Khoai-tay-nam-truffele.jpg', tag:'Đặc trưng', desc:'Khoai tây nghiền béo mịn trộn cùng nấm Truffle đen thượng hạng.'},
  {id:41, name:'Nui Ý Sốt Phô Mai Đút Lò',       cat:'sides',      price:100000, image:'https://storage.googleapis.com/onelife-public/blog.onelife.vn/2021/10/cach-lam-nui-sot-bo-bam-pho-mai-djut-lo-mon-chinh-538824958514.jpg', tag:null, desc:'Nui Macaroni quyện trong xốt phô mai béo ngậy và thịt xông khói đút lò nướng vàng.'},
  {id:42, name:'Nấm Xào Tỏi',                    cat:'sides',      price:100000, image:'https://trixie.com.vn/media/images/article/3491752/cach-lam-nam-thien-nhien-xao-toi%203.jpg', tag:null, desc:'Các loại nấm tươi theo mùa xào xém cạnh cùng bơ tỏi và ngò rí.'},
  {id:43, name:'Sốt Steak Tự Chọn',              cat:'sides',      price:60000,  image:'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTJamwgs7tWnTC2X1Ltta6gLg8ef2JkPMYAG8ZS5ruqpBtq7XlLnRbCNcM&s=10', tag:'Sốt', desc:'Tùy chọn: Chimichurri, Béarnaise, Rượu vang đỏ, Tiêu, Phô mai xanh hoặc Nấm.'}
];


const POSTS = {
  p1:{ chip:'Kiến Thức Bếp Trưởng', title:'Nghệ Thuật Ủ Bò Khô (Dry-Aged Beef) - Bí Quyết Của Bít Tết Hoàn Hảo',
       meta:'12 Tháng 10 · 5 phút đọc · Theo Bếp trưởng Alessandro', image:'https://images.unsplash.com/photo-1558030006-450675393462?w=1200',
       body:[
        'Tại Farm to Table, mọi miếng bít tết bạn thưởng thức đều trải qua ít nhất 34 ngày trong phòng ủ chuyên dụng. Không giống như việc bọc kín thịt trong nilon (wet-aging), ủ khô (dry-aging) là một quá trình để thịt tiếp xúc trực tiếp với luồng không khí lạnh và độ ẩm được kiểm soát nghiêm ngặt.',
        'Trong quá trình này, độ ẩm tự nhiên của thịt bốc hơi, làm hương vị thịt bò cô đặc lại, phong phú và đậm đà hơn - giống như cách một loại rượu vang ngon hoặc phô mai lên men. Đồng thời, các enzyme tự nhiên sẽ phá vỡ các mô liên kết, mang lại độ mềm tan chảy như bơ trên đầu lưỡi.',
        'Sự kiên nhẫn này tốn rất nhiều thời gian và hao hụt trọng lượng, nhưng khi bạn nếm thử miếng Ribeye nướng than hồng rưới bơ thảo mộc của chúng tôi, bạn sẽ hiểu vì sao sự chờ đợi đó là hoàn toàn xứng đáng.']},
  p2:{ chip:'Góc Rượu Vang', title:'Quy Tắc Ghép Đôi: Rượu Vang Và Ẩm Thực Âu Tinh Tế',
       meta:'05 Tháng 10 · 4 phút đọc · Theo Sommelier Team', image:'https://images.unsplash.com/photo-1506377247377-2a5b3b417ebb?w=1200',
       body:[
        'Nguyên tắc "Vang đỏ thịt đỏ, Vang trắng thịt trắng" chưa bao giờ lỗi thời, nhưng sự kết hợp ẩm thực ngày nay còn tinh tế hơn thế. Một ly rượu vang phù hợp sẽ đóng vai trò như một loại gia vị thứ hai, nâng tầm toàn bộ bữa ăn của bạn.',
        'Với một đĩa Mì Ý Carbonara đậm đà vị phô mai Pecorino, một ly vang trắng Chardonnay ủ thùng sồi với độ chua thanh tao sẽ cắt ngang vị béo ngậy, làm sạch vòm miệng sau mỗi miếng. Trong khi đó, món Cừu Nướng Thảo Mộc lại đòi hỏi cấu trúc tannin vững chắc và hương tiêu đen cay nồng từ một chai vang đỏ Syrah.',
        'Đừng ngần ngại hỏi Sommelier (chuyên gia rượu vang) của chúng tôi vào bữa tối tới. Chúng tôi luôn chuẩn bị sẵn những chai vang được rót theo ly (by-the-glass) để bạn trải nghiệm nhiều hương vị khác nhau trong cùng một bữa tiệc.']},
  p3:{ chip:'Câu Chuyện Món Ăn', title:'Tiramisu - Lời Thì Thầm Ngọt Ngào Từ Nước Ý',
       meta:'28 Tháng 9 · 3 phút đọc · Theo Pastry Chef', image:'https://images.unsplash.com/photo-1571115177098-24ec42ed204d?w=1200',
       body:[
        'Trong tiếng Ý, "Tira mi sù" mang nghĩa là "Hãy nâng em lên" hoặc "Kéo em lên đi" - một cái tên hoàn hảo cho món tráng miệng có khả năng vực dậy tinh thần của bất kỳ ai nhờ sự kết hợp giữa espresso đậm đặc và phô mai mascarpone béo ngậy.',
        'Tại nhà hàng của chúng tôi, công thức Tiramisu được giữ nguyên bản tuyệt đối từ vùng Treviso. Chúng tôi không sử dụng kem tươi (whipping cream) hay gelatin để tạo bọt. Độ xốp của kem hoàn toàn đến từ kỹ thuật đánh lòng đỏ trứng cùng đường, sau đó gấp nhẹ nhàng phô mai mascarpone hảo hạng.',
        'Điểm nhấn cuối cùng là những chiếc bánh quy xốp Savoiardi (Ladyfingers) được nhúng chớp nhoáng qua hỗn hợp cà phê espresso nóng hổi pha chút rượu dark rum. Tất cả tạo nên một kết cấu mềm tan, đắng nhẹ vị cacao và nồng nàn men say.']}
};

const TAX_RATE = 0.08, DELIVERY_FEE = 4.95, FREE_OVER = 60;
const fmt = n => new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(n);

/* ============================================================
   MENU RENDER + FILTERING + PAGINATION
============================================================ */
let currentFilter = 'all';
let currentSearch = '';
let currentPage = 1;         
const itemsPerPage = 9;    

function renderMenu() {
  const grid = document.getElementById('menuGrid');
  const keyword = currentSearch.toLowerCase();

  // 1. Lọc mảng kết hợp cả Danh mục và Từ khóa
  const list = PRODUCTS.filter(p => {
    const matchCat = currentFilter === 'all' || p.cat === currentFilter;
    const matchSearch = p.name.toLowerCase().includes(keyword) || (p.desc && p.desc.toLowerCase().includes(keyword));
    return matchCat && matchSearch;
  });

  // Xử lý khi không tìm thấy món
  if (list.length === 0) {
    grid.innerHTML = `
      <div class="col-12 text-center py-5 opacity-50">
        <i class="bi bi-search fs-1"></i>
        <p class="mt-2">Không tìm thấy món ăn nào phù hợp với "${currentSearch}".</p>
      </div>`;
    renderPagination(0);
    return;
  }

  // 2. Tính toán phân trang
  const totalPages = Math.ceil(list.length / itemsPerPage);
  if (currentPage > totalPages) currentPage = totalPages || 1; 
  
  const startIndex = (currentPage - 1) * itemsPerPage;
  const paginatedList = list.slice(startIndex, startIndex + itemsPerPage);

  grid.innerHTML = paginatedList.map((p, i) => `
    <article class="col" data-aos="fade-up" data-aos-delay="${(i % 3) * 100}">
      <div class="dish-card dish-enter" >
        <div class="dish-media">
          <img src="${p.image}" class="tint" alt="${p.name}" loading="lazy">
          ${p.tag ? `<span class="dish-tag">${p.tag}</span>` : ''}
          <button class="dish-zoom" data-quick="${p.id}"><i class="bi bi-arrows-angle-expand"></i></button>
        </div>
        <div class="dish-body">
          <div class="dish-title-row">
            <h3 class="dish-title">${p.name}</h3><span class="leader"></span><span class="dish-price">${fmt(p.price)}</span>
          </div>
          <p class="dish-desc mb-0">${p.desc}</p>
          <div class="d-flex justify-content-between align-items-center mt-auto pt-2">
            <span class="dish-cat">${CATS[p.cat]}</span>
            <button class="btn btn-add" data-add="${p.id}"><i class="bi bi-bag-plus me-1"></i>Thêm</button>
          </div>
        </div>
      </div>
    </article>`).join('');

  renderPagination(totalPages);
}

// Lắng nghe sự kiện gõ phím vào ô tìm kiếm
document.getElementById('searchInput')?.addEventListener('input', e => {
  currentSearch = e.target.value.trim();
  currentPage = 1; 
  renderMenu();
});

function renderPagination(totalPages) {
  const pagination = document.getElementById('menuPagination');
  if (totalPages <= 1) {
    pagination.innerHTML = '';
    return;
  }

  let html = '';
  html += `
    <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
      <button class="page-link" data-page="${currentPage - 1}" aria-label="Trang trước"><i class="bi bi-chevron-left"></i></button>
    </li>`;

  for (let i = 1; i <= totalPages; i++) {
    html += `
    <li class="page-item ${currentPage === i ? 'active' : ''}">
      <button class="page-link" data-page="${i}">${i}</button>
    </li>`;
  }

  html += `
    <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
      <button class="page-link" data-page="${currentPage + 1}" aria-label="Trang sau"><i class="bi bi-chevron-right"></i></button>
    </li>`;

  pagination.innerHTML = html;
}

function setFilter(cat) {
  currentFilter = cat;
  currentPage = 1;
  document.querySelectorAll('.pill').forEach(p => p.classList.toggle('active', p.dataset.filter === cat));
  renderMenu();
}

document.querySelectorAll('.pill').forEach(p => p.addEventListener('click', () => setFilter(p.dataset.filter)));
document.querySelectorAll('[data-filter-jump]').forEach(a => a.addEventListener('click', () => setFilter(a.dataset.filterJump)));

/* ============================================================
   CART (Map id -> qty) with localStorage persistence
============================================================ */
let cart = new Map();
try {
  (JSON.parse(localStorage.getItem('ftt-cart') || '[]')).forEach(([id,q]) => cart.set(+id, q));
} catch(e){ /* fresh start */ }

const save = () => { try { localStorage.setItem('ftt-cart', JSON.stringify([...cart])); } catch(e){} };
const cartQty   = () => [...cart.values()].reduce((a,b)=>a+b, 0);
const cartSub   = () => [...cart].reduce((s,[id,q]) => s + PRODUCTS.find(p=>p.id===id).price * q, 0);
const delivery  = sub => sub >= FREE_OVER ? 0 : DELIVERY_FEE;

function addToCart(id, qty = 1){
  cart.set(id, (cart.get(id) || 0) + qty);
  save(); renderAll();
  const p = PRODUCTS.find(x => x.id === id);
  showToast(`${p.name} đã thêm vào giỏ hàngz`);
  const badge = document.getElementById('cartBadge');
  badge.classList.remove('bump'); void badge.offsetWidth; badge.classList.add('bump');
}
function setQty(id, q){
  q <= 0 ? cart.delete(id) : cart.set(id, q);
  save(); renderAll();
}

/* --- shared HTML builders (used by sidebar AND drawer) --- */
function cartLinesHTML(){
  if (!cart.size) return `
    <div class="cart-empty">
      <i class="bi bi-basket2"></i>
      <p class="mb-3">Giỏ hàng của bạn đang trống —<br>Gian bếp đã sẵn sàng phục vụ.</p>
      <a href="#menu" class="btn btn-cream-outline btn-sm" data-bs-dismiss="offcanvas">Xem thực đơn</a>
    </div>`;
  return [...cart].map(([id,q]) => {
    const p = PRODUCTS.find(x => x.id === id);
    return `
    <div class="cart-line">
      <img src="${p.image}" class="tint" alt="${p.name}">
      <div class="flex-grow-1">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div><div class="cart-name">${p.name}</div><div class="cart-unit">${fmt(p.price)} / món</div></div>
          <button class="cart-x" data-remove="${id}" aria-label="Xóa ${p.name}"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-2">
          <div class="stepper">
            <button data-dec="${id}" aria-label="Giảm số lượng"><i class="bi bi-dash"></i></button>
            <span>${q}</span>
            <button data-inc="${id}" aria-label="Tăng số lượng"><i class="bi bi-plus"></i></button>
          </div>
          <span class="cart-line-total">${fmt(p.price * q)}</span>
        </div>
      </div>
    </div>`;
  }).join('');
}

function cartSummaryHTML(){
  const sub = cartSub(), fee = delivery(sub), tax = sub * TAX_RATE, pct = Math.min(sub / FREE_OVER * 100, 100);
  const note = sub >= FREE_OVER ? 'Bạn đã được miễn phí giao hàng' : `Mua thêm ${fmt(FREE_OVER - sub)} để được miễn phí giao hàng`;
  return `
    <div class="mt-3">
      <div class="progress-free"><span style="width:${pct}%"></span></div>
      <div class="free-note">${note}</div>
    </div>
    <div class="mt-3">
      <div class="sum-row"><span>Tạm tính</span><span class="leader"></span><span>${fmt(sub)}</span></div>
      <div class="sum-row"><span>Phí giao hàng</span><span class="leader"></span><span class="${fee===0?'free':''}">${fee===0?'MIỄN PHÍ':fmt(fee)}</span></div>
      <div class="sum-row"><span>Thuế VAT (8%)</span><span class="leader"></span><span>${fmt(tax)}</span></div>
      <div class="sum-row sum-total"><span>Tổng cộng</span><span class="leader"></span><span>${fmt(sub + fee + tax)}</span></div>
    </div>
    <button class="btn btn-terra w-100 mt-3 open-checkout" data-bs-toggle="modal" data-bs-target="#checkoutModal">
      <i class="bi bi-bag-check me-2"></i>Thanh Toán · ${fmt(sub + fee + tax)}
    </button>`;
}

function renderCartUI(){
  const hasItems = cart.size > 0;
  // sidebar
  document.getElementById('panelLines').innerHTML   = cartLinesHTML();
  document.getElementById('panelSummary').innerHTML = hasItems ? cartSummaryHTML() : '';
  document.getElementById('panelSummary').classList.toggle('d-none', !hasItems);
  // drawer
  document.getElementById('drawerLines').innerHTML   = cartLinesHTML();
  document.getElementById('drawerSummary').innerHTML = hasItems ? cartSummaryHTML() : '';
  document.getElementById('drawerSummary').classList.toggle('d-none', !hasItems);
  document.getElementById('drawerCount').textContent = hasItems ? `(${cartQty()} món)` : '';
  document.querySelectorAll('[data-clear-cart]').forEach(b => b.classList.toggle('d-none', !hasItems));
  // badge
  document.getElementById('cartBadge').textContent = cartQty();
}

function renderAll(){ renderCartUI(); }

/* ============================================================
   QUICK VIEW MODAL
============================================================ */
const qvModal = new bootstrap.Modal('#quickView');

document.addEventListener('click', e => {
  const qBtn = e.target.closest('[data-quick]');
  if (!qBtn) return;
  const p = PRODUCTS.find(x => x.id === +qBtn.dataset.quick);
  qvId = p.id; 
  qvCount = 1;
  
  document.getElementById('qvImg').src = p.image;
  document.getElementById('qvImg').alt = p.name;
  document.getElementById('qvImgMobile').src = p.image; 
  
  const tag = document.getElementById('qvTag');
  tag.classList.toggle('d-none', !p.tag); 
  tag.textContent = p.tag || '';
  
  document.getElementById('qvName').textContent = p.name;
  document.getElementById('qvDesc').textContent = p.desc;
  document.getElementById('qvQty').textContent = 1;
  
  document.getElementById('qvAdd').innerHTML = `<i class="bi bi-bag-plus me-2"></i>Thêm Vào Giỏ Hàng · ${fmt(p.price)}`;
  
  qvModal.show();
});
document.getElementById('qvInc').addEventListener('click', () => { qvCount++; updateQV(); });
document.getElementById('qvDec').addEventListener('click', () => { if (qvCount > 1){ qvCount--; updateQV(); } });
function updateQV(){
  const p = PRODUCTS.find(x => x.id === qvId);
  document.getElementById('qvQty').textContent = qvCount;
  document.getElementById('qvAdd').innerHTML = `<i class="bi bi-bag-plus me-2"></i>Thêm Vào Giỏ Hàng· ${fmt(p.price * qvCount)}`;
}
document.getElementById('qvAdd').addEventListener('click', () => { addToCart(qvId, qvCount); qvModal.hide(); });

/* ============================================================
   CHECKOUT MODAL
============================================================ */
const ckModal = new bootstrap.Modal('#checkoutModal');
const fulMode = () => document.getElementById('fulPickup').checked ? 'pickup' : 'delivery';

function fillCheckout(){
  const sub = cartSub(), mode = fulMode(), fee = mode === 'pickup' ? 0 : delivery(sub);
  const tax = sub * TAX_RATE;
  document.getElementById('ckItems').innerHTML = [...cart].map(([id,q]) => {
    const p = PRODUCTS.find(x => x.id === id);
    return `<div class="sum-row"><span>${p.name} × ${q}</span><span class="leader"></span><span>${fmt(p.price*q)}</span></div>`;
  }).join('');
  document.getElementById('ckTotals').innerHTML = `
    <div class="sum-row"><span>Subtotal</span><span class="leader"></span><span>${fmt(sub)}</span></div>
    <div class="sum-row"><span>${mode === 'pickup' ? 'Pickup' : 'Delivery'}</span><span class="leader"></span><span class="${fee===0?'free':''}">${fee===0?'FREE':fmt(fee)}</span></div>
    <div class="sum-row"><span>Tax (8%)</span><span class="leader"></span><span>${fmt(tax)}</span></div>
    <div class="sum-row sum-total"><span>Total</span><span class="leader"></span><span>${fmt(sub + fee + tax)}</span></div>`;
  document.getElementById('ckBtnTotal').textContent = fmt(sub + fee + tax);
  // address only needed for delivery
  const addr = document.getElementById('ckAddr');
  document.getElementById('addrGroup').classList.toggle('d-none', mode === 'pickup');
  addr.required = mode === 'delivery';
}
document.getElementById('checkoutModal').addEventListener('show.bs.modal', () => { if (cart.size) fillCheckout(); });
document.querySelectorAll('input[name="fulfill"]').forEach(r => r.addEventListener('change', fillCheckout));

document.getElementById('ckForm').addEventListener('submit', e => {
  e.preventDefault();
  const form = e.currentTarget;
  if (!form.checkValidity()){ form.classList.add('was-validated'); return; }
  form.classList.remove('was-validated');
  const btn = document.getElementById('placeOrder');
  btn.querySelector('.btn-label').classList.add('d-none');
  document.getElementById('ckSpinner').classList.remove('d-none');
  btn.disabled = true;
  setTimeout(() => { 
    document.getElementById('ckOrderNo').textContent = 'FTT-' + Math.floor(10000 + Math.random()*90000);
    document.getElementById('ckEta').textContent = fulMode() === 'pickup'
      ? 'Ready for pickup in about 20 minutes at the host stand.'
      : 'Estimated delivery: 30–40 minutes. Still hot, promise.';
    document.getElementById('ckFormPane').classList.add('d-none');
    document.getElementById('ckDonePane').classList.remove('d-none');
    cart.clear(); save(); renderAll();
  }, 1200);
});
document.getElementById('checkoutModal').addEventListener('hidden.bs.modal', () => {
  document.getElementById('ckFormPane').classList.remove('d-none');
  document.getElementById('ckDonePane').classList.add('d-none');
  const btn = document.getElementById('placeOrder');
  btn.disabled = false; btn.querySelector('.btn-label').classList.remove('d-none');
  document.getElementById('ckSpinner').classList.add('d-none');
  document.getElementById('ckForm').classList.remove('was-validated');
});

/* ============================================================
   GLOBAL CLICK DELEGATION (cart ops, clear, demo links, pagination)
============================================================ */
document.addEventListener('click', e => {
  const t = id => e.target.closest(`[data-${id}]`);
  const inc = t('inc'), dec = t('dec'), rem = t('remove'), add = t('add'), clr = t('clear-cart'), demo = t('demo'), page = t('page');
  
  if (inc) setQty(+inc.dataset.inc, (cart.get(+inc.dataset.inc) || 0) + 1);
  if (dec) setQty(+dec.dataset.dec, (cart.get(+dec.dataset.dec) || 0) - 1);
  if (rem) setQty(+rem.dataset.remove, 0);
  if (add) addToCart(+add.dataset.add);
  if (clr){ cart.clear(); save(); renderAll(); showToast('Đã xóa đơn hàng'); }
  if (demo){ e.preventDefault(); showToast('Chức năng demo đang được phát triển'); }

  if (page) {
    const pageBtn = page.closest('.page-item');
    if (!pageBtn.classList.contains('disabled')) {
      currentPage = parseInt(page.dataset.page);
      renderMenu();
      document.getElementById('menu').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }
});

/* ============================================================
   BLOG POST MODAL
============================================================ */
const postModal = new bootstrap.Modal('#postModal');
document.addEventListener('click', e => {
  const trigger = e.target.closest('[data-post]');
  if (!trigger) return;
  e.preventDefault();
  const post = POSTS[trigger.dataset.post];
  document.getElementById('postImg').src = post.image;
  document.getElementById('postImg').alt = post.title;
  document.getElementById('postChip').textContent = post.chip;
  document.getElementById('postTitle').textContent = post.title;
  document.getElementById('postMeta').textContent = post.meta;
  document.getElementById('postBody').innerHTML = post.body.map(p => `<p>${p}</p>`).join('');
  postModal.show();
});

/* ============================================================
   TOAST
============================================================ */
const toastEl = document.getElementById('appToast');
const toast = new bootstrap.Toast(toastEl, { delay: 2300 });
function showToast(msg){
  document.getElementById('toastMsg').textContent = msg;
  toast.show();
}

/* ============================================================
   RESERVATION FORM
============================================================ */
const resForm = document.getElementById('resForm');
document.getElementById('resDate').min = new Date().toISOString().split('T')[0];
resForm.addEventListener('submit', e => {
  e.preventDefault();
  if (!resForm.checkValidity()){ resForm.classList.add('was-validated'); return; }
  const name = document.getElementById('resName').value.trim().split(' ')[0];
  const guests = document.getElementById('resGuests').value;
  const time = document.getElementById('resTime').value;
  const date = new Date(document.getElementById('resDate').value + 'T12:00:00')
                  .toLocaleDateString('en-US', { weekday:'long', month:'long', day:'numeric' });
  document.getElementById('resAlertText').innerHTML =
    `<strong>Table booked, ${name}!</strong> We're holding a table for ${guests.toLowerCase()} on ${date} at ${time}. A confirmation email is on its way.`;
  const alert = document.getElementById('resSuccess');
  alert.classList.remove('d-none'); alert.classList.add('d-flex');
  resForm.reset(); resForm.classList.remove('was-validated');
  alert.scrollIntoView({ behavior:'smooth', block:'center' });
  showToast('Reservation confirmed');
});

/* ============================================================
   NEWSLETTER
============================================================ */
document.getElementById('newsForm').addEventListener('submit', e => {
  e.preventDefault();
  const input = document.getElementById('newsEmail');
  if (!input.checkValidity()){ input.reportValidity(); return; }
  document.getElementById('newsOk').classList.remove('d-none');
  input.value = '';
  showToast('Subscribed to The Field Notes');
});

/* ============================================================
   SMALL UX DETAILS
============================================================ */
/* Highlight today's hours (Monday-first mapping) */
const todayIdx = (new Date().getDay() + 6) % 7;
document.querySelector(`#hoursList li[data-day="${todayIdx}"]`)?.classList.add('today');

/* Navbar shadow on scroll */
const nav = document.querySelector('.main-nav');
addEventListener('scroll', () => nav.classList.toggle('scrolled', scrollY > 10), { passive:true });

/* Close mobile menu after choosing a link */
const navCollapse = document.getElementById('navMenu');
document.querySelectorAll('#navLinks .nav-link').forEach(l =>
  l.addEventListener('click', () => {
    const inst = bootstrap.Collapse.getInstance(navCollapse);
    if (inst && innerWidth < 992) inst.hide();
  }));

/* Scroll-reveal */
AOS.init({
  duration: 800, // Thời gian chạy hiệu ứng (ms)
  once: false,    // Chỉ chạy hiệu ứng 1 lần khi cuộn xuống
  mirror: true,
  offset: 100 ,   // Khoảng cách cuộn trượt (px) trước khi kích hoạt
});


renderMenu();
renderAll();